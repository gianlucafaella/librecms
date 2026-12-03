<?php
declare(strict_types=1);

namespace GF\Core;

use GF\Repositories\Settings;

/**
 * Configurazioni di un profilo con SITE['editions'] (LibreCMS: portfolio, blog, podcast).
 * La configurazione scelta all'installazione e i moduli attivi stanno in gf_settings (edition, modules):
 * un modulo disattivato conserva tabelle e contenuti, ma il sito smette di esporne pagine e funzioni.
 * I profili senza editions (gianlucafaella, culturasommersa) usano l'elenco fisso SITE['modules'].
 */
final class Edition
{
    /** Tipo di contenuto portato da un modulo. */
    public const MODULE_TYPES = ['podcast' => 'podcast', 'music' => 'song'];

    /** Prefissi URL pubblici di ciascun modulo (per togliere dal menu le voci dei moduli spenti). */
    public const MODULE_PATHS = ['podcast' => ['/podcast/', '/serie/'], 'music' => ['/brani/', '/artisti/'], 'authors' => ['/autori/'], 'supporters' => ['/sostenitori/'], 'shop' => ['/negozio/', '/prodotto/', '/carrello/', '/cassa/', '/ordine/', '/download/', '/account/']];

    private static ?array $modules = null;

    public static function configurable(): bool
    {
        return isset(SITE['editions']);
    }

    public static function reset(): void
    {
        self::$modules = null;
    }

    /** Configurazione attiva (null se non ancora scelta o database non disponibile). */
    public static function current(): ?string
    {
        if (!self::configurable() || (!Config::isInstalled() && !Database::connected())) {
            return null;
        }
        try {
            $e = Settings::get('edition');
        } catch (\Throwable) {
            return null; // tabelle non ancora create (installer)
        }
        return isset(SITE['editions'][$e]) ? $e : null;
    }

    public static function info(?string $edition = null): array
    {
        return SITE['editions'][$edition ?? self::current() ?? ''] ?? ['label' => '', 'types' => [], 'modules' => [], 'default' => []];
    }

    /**
     * Aree attive: la configurazione scelta all'installazione (prima, decide la homepage)
     * più quelle attivate dopo dal pannello (gf_settings.areas).
     * @return list<string>
     */
    public static function areas(): array
    {
        $edition = self::current();
        if ($edition === null) {
            return [];
        }
        $extra = array_filter(json_data(Settings::get('areas')), fn ($a) => is_string($a) && isset(SITE['editions'][$a]));
        return array_values(array_unique([$edition, ...$extra]));
    }

    /** Moduli compatibili con le aree attive. */
    public static function compatible(): array
    {
        $mods = [];
        foreach (self::areas() as $a) {
            $mods = [...$mods, ...SITE['editions'][$a]['modules']];
        }
        return array_values(array_unique($mods));
    }

    /** Moduli attivi. */
    public static function modules(): array
    {
        if (!self::configurable()) {
            return SITE['modules'] ?? [];
        }
        if (self::$modules !== null) {
            return self::$modules;
        }
        if (self::current() === null) {
            return []; // nessuna cache: dopo la scelta nell'installer i moduli compaiono subito
        }
        $saved = json_data(Settings::get('modules'));
        return self::$modules = array_values(array_intersect(self::compatible(), $saved));
    }

    /** Tipi di contenuto: quelli delle aree attive più quelli dei moduli attivi. */
    public static function types(): array
    {
        $types = [];
        foreach (self::areas() as $a) {
            $types = [...$types, ...SITE['editions'][$a]['types']];
        }
        foreach (self::MODULE_TYPES as $mod => $type) {
            if (in_array($mod, self::modules(), true)) {
                $types[] = $type;
            }
        }
        return array_values(array_unique($types));
    }

    /**
     * Attiva un'area dopo l'installazione: accende i suoi moduli predefiniti senza spegnere gli altri.
     * Pagine e menu si aggiungono con Starter::area() (solo ciò che manca).
     */
    public static function addArea(string $area): void
    {
        $edition = self::current();
        if ($edition === null || !isset(SITE['editions'][$area]) || in_array($area, self::areas(), true)) {
            throw new \InvalidArgumentException('Area non valida o già attiva');
        }
        $extra = array_values(array_diff(self::areas(), [$edition]));
        Settings::set('areas', json_encode([...$extra, $area]));
        self::reset();
        self::save($edition, [...self::modules(), ...SITE['editions'][$area]['default']]);
    }

    /** Un indirizzo interno appartiene a un modulo spento? */
    public static function urlEnabled(string $url): bool
    {
        foreach (self::MODULE_PATHS as $mod => $prefixes) {
            foreach ($prefixes as $p) {
                if (str_starts_with($url, $p) && !module($mod)) {
                    return false;
                }
            }
        }
        return true;
    }

    /** Salva configurazione e moduli (filtrati su quelli compatibili). */
    public static function save(string $edition, array $modules): void
    {
        if (!isset(SITE['editions'][$edition])) {
            throw new \InvalidArgumentException('Configurazione sconosciuta');
        }
        Settings::set('edition', $edition);
        self::reset();
        $modules = array_values(array_unique(array_intersect(self::compatible(), $modules)));
        if (!\GF\Modules\Pdf::available()) {
            $modules = array_values(array_diff($modules, ['pdf']));
        }
        Settings::set('modules', json_encode($modules));
        self::reset();
    }
}
