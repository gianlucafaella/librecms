<?php
declare(strict_types=1);

namespace GF\Core;

/** Cache HTML su filesystem per visitatori anonimi. Svuotata a ogni modifica dei contenuti. */
final class Cache
{
    private static function dir(): string
    {
        return STORAGE_PATH . '/cache/pages';
    }

    private static function file(string $key): string
    {
        return self::dir() . '/' . hash('sha256', $key) . '.cache';
    }

    private static function scheduleFile(): string
    {
        return STORAGE_PATH . '/cache/next-publish';
    }

    /**
     * Da chiamare dopo ogni modifica dei contenuti: svuota la cache e memorizza
     * l'ora della prossima pubblicazione programmata. Senza cron, la cache viene
     * invalidata alla prima visita successiva a quell'ora.
     */
    public static function contentChanged(): void
    {
        self::flush();
        $next = Database::value("SELECT MIN(published_at) FROM gf_entries WHERE status = 'published' AND published_at > NOW()");
        $next ? file_put_contents(self::scheduleFile(), (string) strtotime((string) $next), LOCK_EX) : @unlink(self::scheduleFile());
    }

    public static function get(string $key): ?array
    {
        $due = @file_get_contents(self::scheduleFile());
        if ($due !== false && time() >= (int) $due) {
            @unlink(self::scheduleFile());
            self::contentChanged();
            return null;
        }
        $f = self::file($key);
        if (!is_file($f)) {
            return null;
        }
        $data = @unserialize((string) file_get_contents($f), ['allowed_classes' => false]);
        return is_array($data) ? $data : null;
    }

    public static function put(string $key, Response $r): void
    {
        if (!is_dir(self::dir())) {
            @mkdir(self::dir(), 0750, true);
        }
        $tmp = self::file($key) . '.tmp';
        file_put_contents($tmp, serialize(['status' => $r->status, 'headers' => $r->headers, 'body' => $r->body]), LOCK_EX);
        rename($tmp, self::file($key));
    }

    public static function flush(): int
    {
        $n = 0;
        foreach (glob(self::dir() . '/*.cache') ?: [] as $f) {
            $n += (int) @unlink($f);
        }
        return $n;
    }

    public static function stats(): array
    {
        $files = glob(self::dir() . '/*.cache') ?: [];
        return ['pages' => count($files), 'bytes' => array_sum(array_map('filesize', $files))];
    }
}
