<?php
declare(strict_types=1);

namespace GF\Update;

use GF\Core\Cache;
use GF\Core\Database;
use GF\Core\Migrator;
use ZipArchive;

/**
 * Aggiornamento del codice da pacchetto ZIP firmato (Ed25519).
 * Struttura: manifest.json (versione, requisiti, sha256 di ogni file), manifest.sig (firma base64), files/<percorso logico>.
 * Flusso: verify() → apply() [manutenzione, copia di ripristino, scrittura atomica] → finish() in una nuova richiesta
 * [migrazioni con il nuovo codice, verifica, fine manutenzione]. In caso di errore: rollback().
 */
final class Updater
{
    public const MAX_PACKAGE = 50 * 1024 * 1024;
    public const MAX_FILES = 3000;

    public static function stateFile(): string
    {
        return STORAGE_PATH . '/update-state.json';
    }

    public static function state(): ?array
    {
        $s = json_decode((string) @file_get_contents(self::stateFile()), true);
        return is_array($s) ? $s : null;
    }

    public static function maintenance(bool $on): void
    {
        $on ? file_put_contents(STORAGE_PATH . '/maintenance.flag', date('c')) : @unlink(STORAGE_PATH . '/maintenance.flag');
    }

    /** @return array{0: ?array, 1: ?string} manifest verificato oppure messaggio d'errore */
    public static function verify(string $zipPath, ?string $publicKey = null, string $currentVersion = GF_VERSION): array
    {
        $publicKey ??= Release::publicKey();
        if (!$publicKey) {
            return [null, 'Chiave pubblica di rilascio assente (app/config/release.pub): impossibile verificare la firma.'];
        }
        if (!is_file($zipPath) || filesize($zipPath) > self::MAX_PACKAGE) {
            return [null, 'Pacchetto mancante o troppo grande.'];
        }
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            return [null, 'Il file non è un archivio ZIP valido.'];
        }
        try {
            if ($zip->numFiles > self::MAX_FILES + 2) {
                return [null, 'Il pacchetto contiene troppi file.'];
            }
            // Dimensioni controllate prima di leggere in memoria (protezione da archivi "bomba").
            $st = $zip->statName('manifest.json');
            if (!$st || $st['size'] > 1024 * 1024) {
                return [null, 'Manifest mancante o troppo grande: non è un pacchetto di aggiornamento.'];
            }
            $json = $zip->getFromName('manifest.json');
            $sig = base64_decode((string) $zip->getFromName('manifest.sig'), true);
            if ($json === false || $sig === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) {
                return [null, 'Manifest o firma mancanti: non è un pacchetto di aggiornamento.'];
            }
            if (!sodium_crypto_sign_verify_detached($sig, $json, $publicKey)) {
                return [null, 'Firma non valida: il pacchetto non proviene dalla tua build o è stato alterato.'];
            }
            $m = json_decode($json, true);
            if (!is_array($m) || ($m['package'] ?? '') !== SITE['package'] . '-update' || !is_array($m['files'] ?? null) || !is_string($m['version'] ?? null)) {
                return [null, 'Manifest non valido.'];
            }
            if (version_compare($m['version'], $currentVersion, '<=')) {
                return [null, "La versione del pacchetto ({$m['version']}) non è più recente di quella installata ($currentVersion)."];
            }
            if (isset($m['min_from']) && version_compare($currentVersion, (string) $m['min_from'], '<')) {
                return [null, "Questo pacchetto richiede almeno la versione {$m['min_from']}: aggiorna prima a una versione intermedia."];
            }
            if (version_compare(PHP_VERSION, (string) ($m['php_min'] ?? SITE['php_min']), '<')) {
                return [null, 'Versione PHP del server insufficiente: serve ' . $m['php_min'] . '.'];
            }
            foreach ((array) ($m['extensions'] ?? []) as $ext) {
                if (!extension_loaded((string) $ext)) {
                    return [null, "Estensione PHP mancante sul server: $ext."];
                }
            }
            $total = 0;
            foreach ($m['files'] as $path => $hash) {
                if (!is_string($path) || !Release::isManaged($path) || !is_string($hash) || !preg_match('/^[a-f0-9]{64}$/', $hash)) {
                    return [null, "Percorso non ammesso nel pacchetto: $path"];
                }
                $st = $zip->statName('files/' . $path);
                if (!$st || $st['size'] > self::MAX_PACKAGE || $total + $st['size'] > self::MAX_PACKAGE * 4) {
                    return [null, "File mancante o troppo grande nel pacchetto: $path"];
                }
                $data = $zip->getFromName('files/' . $path);
                if ($data === false || !hash_equals($hash, hash('sha256', $data))) {
                    return [null, "File mancante o alterato nel pacchetto: $path"];
                }
                $total += strlen($data);
            }
            foreach (['app/bootstrap.php', 'public/index.php'] as $required) {
                if (!isset($m['files'][$required])) {
                    return [null, "Il pacchetto non contiene $required."];
                }
            }
            $free = @disk_free_space(APP_PATH);
            if ($free !== false && $free < $total * 3) {
                return [null, 'Spazio su disco insufficiente per aggiornamento e copia di ripristino.'];
            }
            return [$m, null];
        } finally {
            $zip->close();
        }
    }

    /**
     * Applica i file del pacchetto (già verificato). Crea prima una copia di ripristino dei file toccati.
     * @return ?string errore, null se riuscito (resta da chiamare finish() in una nuova richiesta)
     */
    public static function apply(string $zipPath, array $m, int $userId): ?string
    {
        $from = GF_VERSION;
        $rollback = STORAGE_PATH . '/backups/rollback-' . $from . '-' . date('Ymd-His');
        $old = Release::installedManifest()['files'] ?? [];
        $touched = array_unique([...array_keys($m['files']), ...array_keys($old)]);
        $delete = array_values(array_filter(array_keys($old), fn ($p) => !isset($m['files'][$p]) && Release::isManaged($p)));

        // 1. Copia di ripristino: file esistenti salvati, file nuovi annotati per poterli rimuovere.
        $created = [];
        foreach ($touched as $path) {
            if (!Release::isManaged($path)) {
                continue;
            }
            $abs = Release::absolute($path);
            if (is_file($abs)) {
                $dest = $rollback . '/' . $path;
                @mkdir(dirname($dest), 0750, true);
                if (!copy($abs, $dest)) {
                    return "Impossibile creare la copia di ripristino di $path.";
                }
            } else {
                $created[] = $path;
            }
        }
        @copy(APP_PATH . '/manifest.json', $rollback . '/manifest.json');
        file_put_contents($rollback . '/created.json', json_encode($created));

        file_put_contents(self::stateFile(), json_encode(['from' => $from, 'to' => $m['version'], 'rollback' => $rollback, 'user' => $userId, 'started' => date('c'), 'phase' => 'files']));
        self::maintenance(true);

        // 2. Scrittura: ogni file in un temporaneo e poi rinominato (sostituzione atomica sul singolo file).
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            self::rollback();
            return 'Archivio non leggibile.';
        }
        try {
            foreach ($m['files'] as $path => $hash) {
                $data = $zip->getFromName('files/' . $path);
                if ($data === false || !hash_equals($hash, hash('sha256', $data))) {
                    throw new \RuntimeException("Contenuto inatteso per $path");
                }
                $abs = Release::absolute($path);
                if (!is_dir(dirname($abs)) && !@mkdir(dirname($abs), 0755, true)) {
                    throw new \RuntimeException('Cartella non scrivibile: ' . dirname($path));
                }
                $tmp = $abs . '.gfnew';
                if (file_put_contents($tmp, $data, LOCK_EX) !== strlen($data) || !rename($tmp, $abs)) {
                    @unlink($tmp);
                    throw new \RuntimeException("Scrittura non riuscita: $path");
                }
            }
            foreach ($delete as $path) {
                @unlink(Release::absolute($path));
            }
            $manifest = $m;
            unset($manifest['delete']);
            file_put_contents(APP_PATH . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } catch (\Throwable $e) {
            $zip->close();
            self::rollback();
            return 'Aggiornamento annullato e file ripristinati: ' . $e->getMessage();
        }
        $zip->close();
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        $s = self::state();
        $s['phase'] = 'migrate';
        file_put_contents(self::stateFile(), json_encode($s));
        return null;
    }

    /**
     * Seconda fase, eseguita con il NUOVO codice: migrazioni, verifiche, fine manutenzione.
     * @return array{0: bool, 1: string}
     */
    public static function finish(): array
    {
        $s = self::state();
        if (!$s) {
            return [false, 'Nessun aggiornamento in corso.'];
        }
        try {
            $applied = (new Migrator(Database::pdo()))->migrate();
        } catch (\Throwable $e) {
            return [false, 'Migrazione del database non riuscita: ' . $e->getMessage() . '. Il sito resta in manutenzione: ripristina la versione precedente e, se necessario, il backup del database creato prima dell’aggiornamento.'];
        }
        if (GF_VERSION !== $s['to']) {
            return [false, 'Dopo l’aggiornamento risulta la versione ' . GF_VERSION . " invece di {$s['to']}."];
        }
        $check = Release::integrity();
        if ($check['changed'] || $check['missing']) {
            return [false, 'Verifica dei file non superata: ' . implode(', ', array_slice([...$check['changed'], ...$check['missing']], 0, 5))];
        }
        Cache::flush();
        self::maintenance(false);
        @unlink(self::stateFile());
        return [true, "Aggiornato da {$s['from']} a {$s['to']}." . ($applied ? ' Migrazioni applicate: ' . implode(', ', $applied) . '.' : '')];
    }

    /** Ripristina i file della versione precedente dalla copia salvata prima dell'aggiornamento. */
    public static function rollback(): ?string
    {
        $s = self::state();
        if (!$s || !is_dir($s['rollback'])) {
            return 'Nessuna copia di ripristino disponibile.';
        }
        $dir = $s['rollback'];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
            if (Release::isManaged($rel)) {
                $abs = Release::absolute($rel);
                @mkdir(dirname($abs), 0755, true);
                copy($file->getPathname(), $abs);
            }
        }
        foreach ((array) json_decode((string) @file_get_contents($dir . '/created.json'), true) as $path) {
            if (is_string($path) && Release::isManaged($path)) {
                @unlink(Release::absolute($path));
            }
        }
        if (is_file($dir . '/manifest.json')) {
            copy($dir . '/manifest.json', APP_PATH . '/manifest.json');
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        self::maintenance(false);
        @unlink(self::stateFile());
        Cache::flush();
        return null;
    }
}
