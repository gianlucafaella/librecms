<?php
declare(strict_types=1);

namespace GF\Repositories;

use GF\Core\Database as DB;

final class Settings
{
    private static ?array $cache = null;

    public static function all(): array
    {
        return self::$cache ??= array_column(DB::all('SELECT name, value FROM gf_settings'), 'value', 'name');
    }

    public static function get(string $name, string $default = ''): string
    {
        return (string) (self::all()[$name] ?? $default);
    }

    public static function json(string $name): array
    {
        return json_data(self::all()[$name] ?? null);
    }

    /** Da chiamare se le impostazioni cambiano fuori da questa classe (migrazioni). */
    public static function forget(): void
    {
        self::$cache = null;
    }

    public static function set(string $name, string $value): void
    {
        DB::run('INSERT INTO gf_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$name, $value]);
        self::$cache = null;
    }
}
