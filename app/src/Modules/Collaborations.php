<?php
declare(strict_types=1);

namespace GF\Modules;

use GF\Core\Crypto;
use GF\Core\Database as DB;
use GF\Repositories\Settings;

/**
 * Modulo collaborations: form pubblico per proposte, gestione riservata agli amministratori.
 * Il form non usa la sessione: token firmato con orario (scade, e rifiuta invii troppo rapidi) + controllo dell'origine.
 */
final class Collaborations
{
    public const STATUSES = ['new' => 'Nuova', 'review' => 'In valutazione', 'accepted' => 'Accettata', 'rejected' => 'Non accolta', 'archived' => 'Archiviata'];
    public const TOKEN_MIN = 3;          // secondi: un umano non compila il form più in fretta
    public const TOKEN_MAX = 2 * 3600;
    public const LIMITS = ['name' => 120, 'email' => 190, 'presentation' => 3000, 'project' => 6000];

    public static function token(?int $now = null): string
    {
        $t = (string) ($now ?? time());
        return $t . '.' . Crypto::mac('collab|' . $t);
    }

    public static function validToken(string $token, ?int $now = null): bool
    {
        if (!preg_match('/^(\d{10})\.([a-f0-9]{64})$/', $token, $m) || !hash_equals(Crypto::mac('collab|' . $m[1]), $m[2])) {
            return false;
        }
        $age = ($now ?? time()) - (int) $m[1];
        return $age >= self::TOKEN_MIN && $age <= self::TOKEN_MAX;
    }

    /** @return array{0: ?array, 1: string[]} [riga da salvare, errori] */
    public static function validate(array $in): array
    {
        $v = fn (string $k) => is_string($in[$k] ?? null) ? trim(str_replace("\0", '', $in[$k])) : '';
        $row = ['name' => strip_tags($v('name')), 'email' => mb_strtolower($v('email')), 'presentation' => strip_tags($v('presentation')), 'project' => strip_tags($v('project'))];
        $errors = [];
        if (mb_strlen($row['name']) < 2) {
            $errors[] = 'Indica nome e cognome.';
        }
        if (!filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Indica un indirizzo email valido.';
        }
        if (mb_strlen($row['presentation']) < 20) {
            $errors[] = 'Presentati in qualche riga (almeno 20 caratteri).';
        }
        if (mb_strlen($row['project']) < 20) {
            $errors[] = 'Descrivi il progetto (almeno 20 caratteri).';
        }
        foreach (self::LIMITS as $k => $max) {
            if (mb_strlen($row[$k]) > $max) {
                $errors[] = "Testo troppo lungo (massimo $max caratteri).";
                break;
            }
        }
        if (empty($in['privacy'])) {
            $errors[] = 'Per inviare la proposta serve il consenso al trattamento dei dati.';
        }
        return [$errors ? null : $row, $errors];
    }

    public static function retentionDays(): int
    {
        return max(30, min(3650, (int) Settings::get('collab_retention_days', '365')));
    }

    /** Elimina le richieste più vecchie del periodo di conservazione. Restituisce quante. */
    public static function purge(): int
    {
        $n = (int) DB::value('SELECT COUNT(*) FROM gf_collaborations WHERE created_at < NOW() - INTERVAL ? DAY', [self::retentionDays()]);
        if ($n) {
            DB::run('DELETE FROM gf_collaborations WHERE created_at < NOW() - INTERVAL ? DAY', [self::retentionDays()]);
        }
        return $n;
    }

    /** CSV (UTF-8 con BOM, separatore ;) con neutralizzazione delle formule per Excel/LibreOffice. */
    public static function csv(array $rows): string
    {
        $cell = function ($v): string {
            $v = (string) $v;
            if ($v !== '' && strpbrk($v[0], "=+-@\t\r") !== false) {
                $v = "'" . $v;
            }
            return '"' . str_replace('"', '""', $v) . '"';
        };
        $out = "\xEF\xBB\xBF" . implode(';', array_map($cell, ['ID', 'Data', 'Stato', 'Nome', 'Email', 'Presentazione', 'Progetto', 'Note'])) . "\r\n";
        foreach ($rows as $r) {
            $out .= implode(';', array_map($cell, [$r['id'], $r['created_at'], self::STATUSES[$r['status']] ?? $r['status'], $r['name'], $r['email'], $r['presentation'], $r['project'], $r['admin_notes']])) . "\r\n";
        }
        return $out;
    }
}
