<?php
declare(strict_types=1);

namespace GF\Update;

/**
 * Regole comuni a build, installazione e aggiornamenti: quali file appartengono al codice del CMS
 * e dove si trovano. I percorsi "logici" iniziano con public/ o app/ e vengono mappati su
 * PUBLIC_PATH / APP_PATH (l'app può stare fuori da public_html).
 */
final class Release
{
    /** Radici gestite dagli aggiornamenti. Tutto il resto (config, storage, media caricati, paths.php) non viene mai toccato. */
    public const MANAGED = [
        'public/index.php', 'public/.htaccess', 'public/media/.htaccess', 'public/assets/',
        'app/.htaccess', 'app/bootstrap.php', 'app/site.php', 'app/src/', 'app/views/', 'app/migrations/', 'app/vendor/',
    ];

    public static function isManaged(string $path): bool
    {
        if (!self::isSafe($path)) {
            return false;
        }
        foreach (self::MANAGED as $root) {
            if (str_ends_with($root, '/') ? str_starts_with($path, $root) : $path === $root) {
                return true;
            }
        }
        return false;
    }

    /** Percorso relativo sicuro: niente assoluti, "..", backslash, byte nulli o caratteri di controllo. */
    public static function isSafe(string $path): bool
    {
        return $path !== '' && strlen($path) < 400
            && !preg_match('#(^/|^[a-zA-Z]:|\\\\|\x00|[\x01-\x1f]|(^|/)\.\.?(/|$)|//)#', $path);
    }

    public static function absolute(string $path): string
    {
        return str_starts_with($path, 'public/')
            ? PUBLIC_PATH . '/' . substr($path, 7)
            : APP_PATH . '/' . substr($path, 4);
    }

    /** Manifest dei file installati (scritto dalla build e da ogni aggiornamento). */
    public static function installedManifest(): ?array
    {
        $m = json_decode((string) @file_get_contents(APP_PATH . '/manifest.json'), true);
        return is_array($m) && isset($m['files']) ? $m : null;
    }

    /** File del codice modificati o mancanti rispetto al manifest (controllo di integrità). */
    public static function integrity(): array
    {
        $m = self::installedManifest();
        if (!$m) {
            return ['available' => false, 'changed' => [], 'missing' => []];
        }
        $changed = $missing = [];
        foreach ($m['files'] as $path => $hash) {
            $abs = self::absolute($path);
            if (!is_file($abs)) {
                $missing[] = $path;
            } elseif (!hash_equals($hash, hash_file('sha256', $abs))) {
                $changed[] = $path;
            }
        }
        return ['available' => true, 'version' => $m['version'] ?? '?', 'changed' => $changed, 'missing' => $missing];
    }

    public static function publicKey(): ?string
    {
        $k = trim((string) @file_get_contents(CONFIG_PATH . '/release.pub'));
        $raw = base64_decode($k, true);
        return $raw !== false && strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES ? $raw : null;
    }
}
