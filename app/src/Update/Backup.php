<?php
declare(strict_types=1);

namespace GF\Update;

use GF\Admin\StructuredForm;
use GF\Core\Cache;
use GF\Core\Database as DB;
use GF\Core\HtmlCleaner;
use GF\Core\MediaStore;
use ZipArchive;

/**
 * Backup dei contenuti (database + file caricati) in uno ZIP salvato in app/storage/backups (mai pubblico).
 * Utenti, token, codici 2FA e registro attività non sono inclusi: il ripristino non cambia chi può accedere.
 * Serve anche per trasferire i contenuti dall'ambiente locale al sito online.
 */
final class Backup
{
    /** File dei prodotti digitali (modulo shop), fuori dalla cartella pubblica: storage/shop-files. */
    private const SHOP_FILE = '#^shop-files/[a-f0-9]{32}\.[a-z0-9]{1,10}$#';

    public const TABLES = ['gf_settings', 'gf_media', 'gf_pages', 'gf_entries', 'gf_terms', 'gf_entry_terms', 'gf_redirects', 'gf_revisions'];
    /** Tabelle dei moduli opzionali: incluse solo se il modulo è attivo sul sito. */
    private const MODULE_TABLES = ['authors' => ['gf_authors', 'gf_entry_authors'], 'supporters' => ['gf_supporters', 'gf_supporter_entries'],
        'shop' => ['gf_products', 'gf_product_categories', 'gf_product_variants', 'gf_product_category_map', 'gf_product_attrs',
            'gf_coupons', 'gf_shipping_zones', 'gf_shipping_rates', 'gf_tax_rates', 'gf_orders', 'gf_order_items', 'gf_payment_events', 'gf_order_downloads']];
    public const FORMAT = 'gf-backup-1';
    private const MAX_UNCOMPRESSED = 1024 * 1024 * 1024;
    private const MAX_DATA_JSON = 200 * 1024 * 1024;
    private const MEDIA_EXT = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif', 'pdf', 'mp4', 'webm', 'mp3', 'm4a', 'ogg'];

    /** Tabelle salvate da questo sito: quelle del core più quelle dei moduli attivi (o compatibili e spenti: i contenuti restano). */
    public static function tables(): array
    {
        $t = self::TABLES;
        $known = \GF\Core\Edition::configurable() ? \GF\Core\Edition::compatible() : [];
        foreach (self::MODULE_TABLES as $module => $list) {
            if (module($module) || (in_array($module, $known, true) && \GF\Core\Database::value('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$list[0]]))) {
                array_push($t, ...$list);
            }
        }
        return $t;
    }

    public static function dir(): string
    {
        $d = STORAGE_PATH . '/backups';
        if (!is_dir($d)) {
            @mkdir($d, 0750, true);
        }
        return $d;
    }

    public static function list(): array
    {
        $out = [];
        foreach (glob(self::dir() . '/*.zip') ?: [] as $f) {
            $out[] = ['name' => basename($f), 'size' => filesize($f), 'time' => filemtime($f)];
        }
        usort($out, fn ($a, $b) => $b['time'] <=> $a['time']);
        return $out;
    }

    /** Percorso di un backup esistente dato il nome (solo nomi semplici dentro la cartella backups). */
    public static function path(string $name): ?string
    {
        if (!preg_match('/^[a-zA-Z0-9._-]+\.zip$/', $name)) {
            return null;
        }
        $p = self::dir() . '/' . $name;
        return is_file($p) ? $p : null;
    }

    /**
     * Un backup può arrivare da fuori (file caricato o copiato via FTP): ogni riga viene ripulita con le stesse
     * regole dell'editor prima di essere inserita. Righe non riparabili interrompono il ripristino.
     */
    public static function sanitizeRow(string $table, array $row): array
    {
        $text = fn (string $k) => isset($row[$k]) ? strip_tags((string) $row[$k]) : ($row[$k] ?? null);
        $json = fn (?string $v) => $v === null ? null : json_encode(StructuredForm::sanitize(json_data($v)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        switch ($table) {
            case 'gf_entries':
            case 'gf_pages':
                foreach (['title', 'excerpt', 'seo_title', 'seo_description'] as $k) {
                    if (array_key_exists($k, $row)) {
                        $row[$k] = $text($k);
                    }
                }
                if (isset($row['body'])) {
                    $row['body'] = HtmlCleaner::clean((string) $row['body']);
                }
                if (array_key_exists('data', $row)) {
                    $row['data'] = $json(isset($row['data']) ? (string) $row['data'] : null);
                }
                if (array_key_exists('canonical', $row) && !preg_match('#^(https?://|/)#', (string) $row['canonical'])) {
                    $row['canonical'] = null;
                }
                break;
            case 'gf_revisions':
                $rev = json_data(isset($row['data']) ? (string) $row['data'] : null);
                $row['data'] = json_encode(self::sanitizeRow('gf_entries', $rev), JSON_UNESCAPED_UNICODE);
                break;
            case 'gf_media':
                $p = (string) ($row['path'] ?? '');
                if (!str_starts_with($p, 'uploads/') || !Release::isSafe($p) || !in_array(strtolower(pathinfo($p, PATHINFO_EXTENSION)), self::MEDIA_EXT, true)) {
                    throw new \RuntimeException('Percorso media non valido nel backup: ' . $p);
                }
                foreach (['alt', 'title'] as $k) {
                    if (array_key_exists($k, $row)) {
                        $row[$k] = $text($k);
                    }
                }
                break;
            case 'gf_settings':
                if (isset($row['value'])) {
                    $name = (string) ($row['name'] ?? '');
                    $v = (string) $row['value'];
                    $row['value'] = match (true) {
                        $name === 'socials' => json_encode(array_values(array_filter(StructuredForm::sanitize(json_data($v)),
                            fn ($s) => is_array($s) && preg_match('#^https?://#', (string) ($s['url'] ?? '')))), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                        str_ends_with($name, '_url') => safe_url(strip_tags($v)),
                        default => strip_tags($v),
                    };
                }
                break;
            case 'gf_authors':
            case 'gf_supporters':
                foreach (['name', 'category'] as $k) {
                    if (array_key_exists($k, $row)) {
                        $row[$k] = $text($k);
                    }
                }
                foreach (['bio', 'description'] as $k) {
                    if (isset($row[$k])) {
                        $row[$k] = HtmlCleaner::clean((string) $row[$k]) ?: null;
                    }
                }
                if (isset($row['website'])) {
                    $row['website'] = safe_url(strip_tags((string) $row['website'])) ?: null;
                }
                break;
            case 'gf_redirects':
                if (!str_starts_with((string) ($row['source'] ?? ''), '/') || (($row['target'] ?? null) !== null && !preg_match('#^(/|https?://)#', (string) $row['target']))) {
                    throw new \RuntimeException('Regola di redirect non valida nel backup.');
                }
                break;
        }
        return $row;
    }

    /** @return string percorso dello ZIP creato */
    public static function export(bool $withMedia = true, string $label = 'backup'): string
    {
        $file = self::dir() . '/' . $label . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new \RuntimeException('Impossibile creare il file di backup.');
        }
        $tables = [];
        foreach (self::tables() as $t) {
            $tables[$t] = DB::all("SELECT * FROM `$t`");
        }
        $zip->addFromString('data.json', json_encode(['format' => self::FORMAT, 'cms_version' => GF_VERSION, 'created_at' => date('c'), 'with_media' => $withMedia, 'tables' => $tables], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        if ($withMedia && is_dir(MediaStore::dir() . '/uploads')) {
            $base = MediaStore::dir();
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base . '/uploads', \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile() && in_array(strtolower($f->getExtension()), self::MEDIA_EXT, true)) {
                    $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($base) + 1));
                    $zip->addFile($f->getPathname(), 'media/' . $rel);
                    $zip->setCompressionName('media/' . $rel, ZipArchive::CM_STORE); // immagini già compresse: meno CPU
                }
            }
        }
        if ($withMedia && is_dir(STORAGE_PATH . '/shop-files')) {
            foreach (glob(STORAGE_PATH . '/shop-files/*') ?: [] as $f) {
                if (is_file($f) && preg_match(self::SHOP_FILE, 'shop-files/' . basename($f))) {
                    $zip->addFile($f, 'shop-files/' . basename($f));
                }
            }
        }
        if (!$zip->close()) {
            @unlink($file);
            throw new \RuntimeException('Scrittura del backup non riuscita (spazio su disco?).');
        }
        @chmod($file, 0640);
        return $file;
    }

    /**
     * Ripristina un backup sostituendo i contenuti. Prima crea automaticamente un backup dello stato attuale.
     * @return array{0: ?string, 1: ?string} [errore, nome del backup di sicurezza]
     */
    public static function restore(string $file): array
    {
        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::RDONLY) !== true) {
            return ['Il file non è un archivio ZIP valido.', null];
        }
        try {
            $st = $zip->statName('data.json');
            if (!$st || $st['size'] > self::MAX_DATA_JSON) {
                return ['data.json mancante o troppo grande.', null];
            }
            $data = json_decode((string) $zip->getFromName('data.json'), true);
            if (!is_array($data) || ($data['format'] ?? '') !== self::FORMAT || !is_array($data['tables'] ?? null)) {
                return ['Non è un backup di questo CMS.', null];
            }
            if (version_compare((string) ($data['cms_version'] ?? '0'), GF_VERSION, '>')) {
                return ['Il backup proviene da una versione più recente del CMS (' . $data['cms_version'] . '): aggiorna prima il CMS.', null];
            }
            // Validazione completa prima di toccare qualsiasi dato. Le tabelle dei moduli si sostituiscono solo se
            // il backup le contiene: un backup più vecchio, senza quel modulo, non le svuota.
            $tables = array_values(array_filter(self::tables(), fn ($t) => in_array($t, self::TABLES, true) || array_key_exists($t, $data['tables'])));
            $columns = [];
            foreach ($tables as $t) {
                $rows = $data['tables'][$t] ?? [];
                if (!is_array($rows) || !array_is_list($rows)) {
                    return ["Tabella $t non valida nel backup.", null];
                }
                $columns[$t] = array_column(DB::all("SHOW COLUMNS FROM `$t`"), 'Field');
            }
            $media = [];
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $st = $zip->statIndex($i);
                $name = $st['name'];
                if ($name === 'data.json' || str_ends_with($name, '/')) {
                    continue;
                }
                if (preg_match(self::SHOP_FILE, $name)) {
                    $total += $st['size'];
                    $media[$i] = [STORAGE_PATH . '/' . $name, (int) $st['size']];
                    continue;
                }
                $rel = substr($name, 6);
                if (!str_starts_with($name, 'media/uploads/') || !Release::isSafe($rel) || !in_array(strtolower(pathinfo($rel, PATHINFO_EXTENSION)), self::MEDIA_EXT, true)) {
                    return ["Percorso non ammesso nel backup: $name", null];
                }
                $total += $st['size'];
                $media[$i] = [MediaStore::dir() . '/' . $rel, (int) $st['size']];
            }
            if ($total > self::MAX_UNCOMPRESSED) {
                return ['Backup troppo grande da ripristinare su questo server.', null];
            }
            $free = @disk_free_space(MediaStore::dir());
            if ($free !== false && $free < $total + 50 * 1024 * 1024) {
                return ['Spazio su disco insufficiente per il ripristino.', null];
            }

            $safety = basename(self::export(true, 'pre-ripristino'));

            $pdo = DB::pdo();
            $pdo->beginTransaction();
            try {
                DB::run('SET FOREIGN_KEY_CHECKS = 0');
                foreach (array_reverse($tables) as $t) {
                    DB::run("DELETE FROM `$t`");
                }
                $userIds = array_flip(array_map('intval', array_column(DB::all('SELECT id FROM gf_users'), 'id')));
                foreach ($tables as $t) {
                    foreach ($data['tables'][$t] ?? [] as $row) {
                        if (!is_array($row)) {
                            throw new \RuntimeException("Riga non valida in $t");
                        }
                        $row = self::sanitizeRow($t, array_intersect_key($row, array_flip($columns[$t])));
                        if (in_array($t, ['gf_revisions', 'gf_authors'], true) && isset($row['user_id']) && !isset($userIds[(int) $row['user_id']])) {
                            $row['user_id'] = null; // utente non presente su questo sito
                        }
                        if ($row) {
                            DB::insert($t, $row);
                        }
                    }
                }
                DB::run('SET FOREIGN_KEY_CHECKS = 1');
                $pdo->commit();
            } catch (\Throwable $e) {
                $pdo->rollBack();
                DB::run('SET FOREIGN_KEY_CHECKS = 1');
                return ['Ripristino annullato, nessun dato modificato: ' . $e->getMessage(), $safety];
            }

            foreach ($media as $i => [$dest, $size]) {
                $rel = basename($dest);
                if (!is_dir(dirname($dest)) && !@mkdir(dirname($dest), 0755, true)) {
                    return ['Dati ripristinati, ma la cartella media non è scrivibile.', $safety];
                }
                $in = $zip->getStream($zip->getNameIndex($i));
                $out = fopen($dest . '.gfnew', 'wb');
                // Copia limitata alla dimensione dichiarata: un archivio manipolato non può riempire il disco.
                if (!$in || !$out || stream_copy_to_stream($in, $out, $size + 1) !== $size) {
                    $out && fclose($out);
                    @unlink($dest . '.gfnew');
                    return ["Dati ripristinati, ma il file $rel non è stato scritto.", $safety];
                }
                fclose($in);
                fclose($out);
                rename($dest . '.gfnew', $dest);
            }
            Cache::flush();
            return [null, $safety];
        } finally {
            $zip->close();
        }
    }
}
