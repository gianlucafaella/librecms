<?php
declare(strict_types=1);

namespace GF\Core;

/**
 * Rate limiting persistente su filesystem (funziona anche prima che esista il database,
 * es. nell'installer). Finestra fissa con lock esclusivo.
 */
final class RateLimiter
{
    public function __construct(private int $max, private int $window)
    {
    }

    private function file(string $key): string
    {
        return STORAGE_PATH . '/ratelimit/' . hash('sha256', $key) . '.json';
    }

    /** Registra un tentativo e restituisce true se ancora entro il limite. */
    public function hit(string $key): bool
    {
        return $this->withState($key, function (array $s): array {
            $s['count']++;
            return $s;
        })['count'] <= $this->max;
    }

    public function tooMany(string $key): bool
    {
        return $this->withState($key, fn (array $s): array => $s)['count'] >= $this->max;
    }

    public function clear(string $key): void
    {
        @unlink($this->file($key));
    }

    private function withState(string $key, callable $fn): array
    {
        $fh = fopen($this->file($key), 'c+');
        if ($fh === false) {
            throw new \RuntimeException('Rate limiter non scrivibile');
        }
        flock($fh, LOCK_EX);
        $s = json_decode((string) stream_get_contents($fh), true);
        if (!is_array($s) || time() - ($s['start'] ?? 0) > $this->window) {
            $s = ['start' => time(), 'count' => 0];
        }
        $s = $fn($s);
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($s));
        flock($fh, LOCK_UN);
        fclose($fh);
        return $s;
    }
}
