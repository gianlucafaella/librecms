<?php
declare(strict_types=1);

namespace GF\Core;

/** Configurazione caricata da app/config/config.php (generato dall'installer). */
final class Config
{
    private static array $data = [];

    public static function load(array $data): void
    {
        self::$data = $data;
    }

    public static function loadFile(string $file): bool
    {
        if (!is_file($file)) {
            return false;
        }
        self::$data = require $file;
        return true;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::$data;
        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }
        return $value;
    }

    public static function set(string $key, mixed $value): void
    {
        $ref = &self::$data;
        foreach (explode('.', $key) as $part) {
            $ref = &$ref[$part];
        }
        $ref = $value;
    }

    public static function isInstalled(): bool
    {
        return is_file(CONFIG_PATH . '/installed.lock') && is_file(CONFIG_PATH . '/config.php');
    }

    /** Scrive il file di configurazione in modo atomico, con permessi ristretti. */
    public static function write(string $file, array $data): void
    {
        $php = "<?php\n// Generato dall'installer il " . date('c') . ". Non pubblicare.\nreturn " . var_export($data, true) . ";\n";
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($tmp, $php, LOCK_EX) === false) {
            throw new \RuntimeException('Impossibile scrivere ' . basename($file));
        }
        @chmod($tmp, 0640);
        rename($tmp, $file);
    }
}
