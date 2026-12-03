<?php
declare(strict_types=1);

namespace GF\Services;

use GF\Repositories\Settings;

/**
 * Marchio modificabile dal pannello (LibreCMS): nome, logo, favicon e colori.
 * I colori diventano variabili CSS servite da /brand.css (niente stili inline: CSP), con varianti
 * calcolate per mantenere il contrasto AA del testo su fondo chiaro e scuro e sui pulsanti.
 */
final class Branding
{
    public const DEFAULT_PRIMARY = '#2F5BEA';
    public const DEFAULT_ACCENT = '#F5B700';
    public const DEFAULT_LOGO = '/assets/img/librecms-logo.svg';
    public const DEFAULT_FAVICON = '/assets/img/librecms-favicon.svg';

    public static function primary(): string
    {
        return self::color(Settings::get('brand_primary')) ?? self::DEFAULT_PRIMARY;
    }

    public static function accent(): string
    {
        return self::color(Settings::get('brand_accent')) ?? self::DEFAULT_ACCENT;
    }

    public static function color(string $hex): ?string
    {
        return preg_match('/^#[0-9a-f]{6}$/i', trim($hex)) ? strtoupper(trim($hex)) : null;
    }

    public static function logo(): string
    {
        $p = Settings::get('brand_logo');
        return $p !== '' ? '/media/' . $p : self::DEFAULT_LOGO;
    }

    public static function favicon(): string
    {
        $p = Settings::get('brand_favicon');
        return $p !== '' ? '/media/' . $p : self::DEFAULT_FAVICON;
    }

    /** Cambia quando cambia il marchio: per l'URL di /brand.css (cache del browser a lungo termine). */
    public static function version(): string
    {
        return substr(md5(self::primary() . self::accent() . GF_VERSION), 0, 10);
    }

    public static function css(): string
    {
        $p = self::primary();
        $a = self::accent();
        [$r, $g, $b] = self::rgb($p);
        $vars = fn (array $v) => implode(' ', array_map(fn ($k, $x) => "--$k: $x;", array_keys($v), $v));
        return "/* Marchio LibreCMS: generato dalle impostazioni (Aspetto) */\n"
            . ':root { ' . $vars([
                'brand' => $p, 'accent' => $p, 'accent-2' => $a,
                'accent-btn' => self::forText($p, '#FFFFFF', -1),
                'accent-text' => self::forText($p, '#111111', 1),
                'accent-2-text' => self::forText($a, '#111111', 1),
                'glow' => "rgba($r, $g, $b, .35)",
            ]) . " }\n"
            . '[data-theme="light"] { ' . $vars([
                'accent-text' => self::forText($p, '#F7F7F5', -1),
                'accent-2-text' => self::forText($a, '#F7F7F5', -1),
                'glow' => "rgba($r, $g, $b, .22)",
            ]) . " }\n";
    }

    /** Colore il più vicino possibile a $hex con contrasto ≥ 4.5 su $bg: $dir -1 scurisce, +1 schiarisce. */
    public static function forText(string $hex, string $bg, int $dir): string
    {
        $c = self::rgb($hex);
        for ($i = 0; $i < 40 && self::contrast($c, self::rgb($bg)) < 4.5; $i++) {
            $c = array_map(fn ($v) => (int) max(0, min(255, $dir < 0 ? $v * 0.92 : $v + (255 - $v) * 0.12)), $c);
        }
        return sprintf('#%02X%02X%02X', ...$c);
    }

    public static function contrast(array $a, array $b): float
    {
        [$l1, $l2] = [self::luminance($a), self::luminance($b)];
        return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
    }

    private static function luminance(array $rgb): float
    {
        $f = fn (int $v) => ($s = $v / 255) <= 0.03928 ? $s / 12.92 : (($s + 0.055) / 1.055) ** 2.4;
        return 0.2126 * $f($rgb[0]) + 0.7152 * $f($rgb[1]) + 0.0722 * $f($rgb[2]);
    }

    /** @return array{0: int, 1: int, 2: int} */
    public static function rgb(string $hex): array
    {
        $h = ltrim($hex, '#');
        return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))];
    }
}
