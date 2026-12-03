<?php
declare(strict_types=1);

namespace GF\Install;

/** Controlli di compatibilità dell'hosting. Stato: ok | fail | warn (opzionale / non verificabile). */
final class Checks
{
    public static function isDevServer(): bool
    {
        return PHP_SAPI === 'cli-server';
    }

    public static function appInsideDocroot(): bool
    {
        $pub = realpath(PUBLIC_PATH);
        $app = realpath(APP_PATH);
        return $pub !== false && $app !== false && str_starts_with($app . DIRECTORY_SEPARATOR, $pub . DIRECTORY_SEPARATOR);
    }

    public static function serverSoftware(): string
    {
        $s = (string) ($_SERVER['SERVER_SOFTWARE'] ?? '');
        return match (true) {
            self::isDevServer() => 'PHP built-in (sviluppo)',
            stripos($s, 'litespeed') !== false => 'LiteSpeed',
            stripos($s, 'apache') !== false => 'Apache',
            stripos($s, 'nginx') !== false => 'nginx',
            default => $s !== '' ? $s : 'Sconosciuto',
        };
    }

    public static function run(string $baseUrl): array
    {
        $r = [];
        $add = function (string $group, string $label, string $status, string $detail = '') use (&$r): void {
            $r[] = compact('group', 'label', 'status', 'detail');
        };

        $add('PHP', 'Versione PHP ≥ ' . SITE['php_min'], version_compare(PHP_VERSION, SITE['php_min'], '>=') ? 'ok' : 'fail', PHP_VERSION);
        foreach (['pdo_mysql' => 'PDO MySQL', 'openssl' => 'OpenSSL', 'sodium' => 'Sodium (cifratura 2FA)', 'mbstring' => 'mbstring', 'fileinfo' => 'fileinfo (controllo upload)', 'json' => 'JSON', 'session' => 'Sessioni'] as $ext => $label) {
            $add('Estensioni', $label, extension_loaded($ext) ? 'ok' : 'fail');
        }
        $add('Estensioni', 'ZipArchive (setup.php e aggiornamenti)', class_exists(\ZipArchive::class) ? 'ok' : 'warn', 'Opzionale per l’installazione da pannello');
        $gd = function_exists('gd_info') ? gd_info() : [];
        $add('Estensioni', 'GD con WebP (ottimizzazione immagini)', !empty($gd['WebP Support']) ? 'ok' : 'warn', 'Opzionale');
        $add('Sicurezza', 'Hash password Argon2id', defined('PASSWORD_ARGON2ID') ? 'ok' : 'warn', defined('PASSWORD_ARGON2ID') ? '' : 'Verrà usato bcrypt');

        foreach (['app/config' => CONFIG_PATH, 'app/storage' => STORAGE_PATH, 'media' => PUBLIC_PATH . '/media'] as $label => $dir) {
            $add('Permessi', 'Scrittura in ' . $label, is_dir($dir) && is_writable($dir) ? 'ok' : 'fail');
        }
        $add('Permessi', 'Salvataggio sessioni', session_status() === PHP_SESSION_ACTIVE ? 'ok' : 'fail');

        $local = in_array(parse_url($baseUrl, PHP_URL_HOST), ['localhost', '127.0.0.1', '::1'], true);
        $add('Server', 'HTTPS attivo', is_https() ? 'ok' : ($local ? 'warn' : 'fail'), is_https() ? '' : ($local ? 'Ammesso solo in locale' : 'Obbligatorio in produzione'));

        $sw = self::serverSoftware();
        $inside = self::appInsideDocroot();
        $add('Server', 'Web server rilevato', $sw === 'nginx' && $inside ? 'fail' : 'ok', $sw . ($sw === 'nginx' && $inside ? ': .htaccess ignorato, sposta app/ fuori da public_html' : ''));
        $add('Server', 'Cartella app/ fuori dalla document root', $inside ? 'warn' : 'ok', $inside ? 'Dentro public_html: protezione affidata alle regole server (verificata sotto)' : 'Configurazione consigliata');

        $upload = ini_get('upload_max_filesize') . ' / post ' . ini_get('post_max_size');
        $add('Server', 'Limiti upload', 'ok', $upload);

        foreach (self::httpChecks($baseUrl, $inside) as $c) {
            $add('Verifiche HTTP reali', ...$c);
        }
        return $r;
    }

    /** Richieste HTTP vere verso il sito stesso: rewriting, file riservati, esecuzione script in /media. */
    private static function httpChecks(string $base, bool $inside): array
    {
        if (self::isDevServer()) {
            // Il server integrato è single-thread: una richiesta verso sé stesso andrebbe in stallo.
            return [
                ['URL rewriting', 'warn', 'Non verificabile sul server di sviluppo'],
                ['File riservati non scaricabili', 'warn', 'Non verificabile sul server di sviluppo'],
                ['Nessuna esecuzione di script in /media', 'warn', 'Non verificabile sul server di sviluppo'],
            ];
        }
        $out = [];
        [$code, $body] = self::fetch($base . '/__gf/rewrite-check');
        $out[] = ['URL rewriting', $code === 200 && trim($body) === 'gf-rewrite-ok' ? 'ok' : 'fail', $code ? "HTTP $code" : 'Richiesta non riuscita'];

        if ($inside) {
            $exposed = [];
            foreach (['/app/bootstrap.php', '/app/config/', '/app/storage/', '/app/migrations/001_schema.php'] as $p) {
                [$c, $b] = self::fetch($base . $p);
                if ($c === 200 && $b !== '') {
                    $exposed[] = $p;
                }
                if ($c === 0) {
                    $exposed[] = $p . ' (non verificabile)';
                }
            }
            $out[] = ['File riservati non scaricabili', $exposed ? 'fail' : 'ok', $exposed ? 'Esposti: ' . implode(', ', $exposed) : 'Risposta 403/404'];
        } else {
            $out[] = ['File riservati non scaricabili', 'ok', 'app/ fuori dalla document root'];
        }

        $probe = PUBLIC_PATH . '/media/__gf_probe.php';
        $ok = false;
        if (@file_put_contents($probe, '<?php echo "GF" . "EXEC";') !== false) {
            [$c, $b] = self::fetch($base . '/media/__gf_probe.php');
            $ok = !str_contains($b, 'GFEXEC');
            @unlink($probe);
        }
        $out[] = ['Nessuna esecuzione di script in /media', $ok ? 'ok' : 'fail', $ok ? '' : 'Il server esegue PHP nella cartella media'];
        return $out;
    }

    /** @return array{0:int,1:string} */
    private static function fetch(string $url): array
    {
        $ctx = stream_context_create(['http' => ['timeout' => 6, 'ignore_errors' => true, 'follow_location' => 0], 'ssl' => ['verify_peer' => true]]);
        $body = @file_get_contents($url, false, $ctx, 0, 65536);
        $code = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
                $code = (int) $m[1];
            }
        }
        return [$code, $body === false ? '' : $body];
    }
}
