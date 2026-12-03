<?php
declare(strict_types=1);

namespace GF\Modules;

use GF\Core\Database as DB;
use GF\Repositories\Content;
use GF\Repositories\Settings;

/**
 * Modulo homesections: homepage a sezioni attivabili e riordinabili dal pannello (pagina Homepage).
 * Ordine e stato in gf_settings.home_sections (JSON [{key, on}]); i testi stanno nei dati della pagina home.
 * Le query partono solo per le sezioni attive; nessuna immagine degli articoli in homepage.
 */
final class HomeSections
{
    public const ALL = [
        'intro' => 'Presentazione', 'mission' => 'Missione e filosofia', 'explore' => 'Esplora (card verso le pagine)', 'latest' => 'Articoli recenti', 'featured' => 'Articoli in evidenza',
        'categories' => 'Categorie editoriali', 'authors' => 'Autori', 'collaborate' => 'Invito a collaborare', 'support' => 'Sostegno al progetto',
        'social' => 'Collegamenti social',
    ];

    /** Sezioni disponibili con i moduli attivi. */
    public static function available(): array
    {
        $need = ['authors' => module('authors'), 'collaborate' => module('collaborations'), 'support' => module('stripe') || module('supporters')];
        return array_filter(self::ALL, fn ($k) => $need[$k] ?? true, ARRAY_FILTER_USE_KEY);
    }

    /** [[key, on], …] nell'ordine salvato; le sezioni nuove o mai salvate in coda, attive. */
    public static function config(): array
    {
        $available = self::available();
        $out = [];
        foreach (json_data(Settings::get('home_sections')) as $s) {
            $k = is_array($s) ? (string) ($s['key'] ?? '') : '';
            if (isset($available[$k]) && !isset($out[$k])) {
                $out[$k] = ['key' => $k, 'on' => !empty($s['on'])];
            }
        }
        foreach ($available as $k => $_) {
            $out[$k] ??= ['key' => $k, 'on' => true];
        }
        return array_values($out);
    }

    /** Dal form: sections[key][on|order] → JSON da salvare. */
    public static function fromInput(mixed $posted): string
    {
        $posted = is_array($posted) ? $posted : [];
        $rows = [];
        $i = 0;
        foreach (self::config() as $s) {
            $p = is_array($posted[$s['key']] ?? null) ? $posted[$s['key']] : [];
            $rows[] = ['key' => $s['key'], 'on' => !empty($p['on']), 'o' => (int) ($p['order'] ?? 0), 'i' => $i++];
        }
        usort($rows, fn ($a, $b) => [$a['o'], $a['i']] <=> [$b['o'], $b['i']]);
        return (string) json_encode(array_map(fn ($r) => ['key' => $r['key'], 'on' => $r['on']], $rows));
    }

    /** Dati delle sole sezioni attive, nell'ordine scelto: [key => dati]. */
    public static function build(): array
    {
        $out = [];
        foreach (self::config() as $s) {
            if ($s['on']) {
                $out[$s['key']] = match ($s['key']) {
                    'latest' => ['posts' => Content::entries('post', 6), 'total' => Content::count('post')],
                    'featured' => ['posts' => DB::all("SELECT * FROM gf_entries WHERE type = 'post' AND featured = 1 AND status = 'published' AND published_at <= NOW() ORDER BY published_at DESC LIMIT 3")],
                    'categories' => ['terms' => self::categories()],
                    'authors' => ['authors' => DB::all("SELECT a.slug, a.name, a.bio, COUNT(DISTINCT e.id) AS n FROM gf_authors a
                        JOIN gf_entry_authors ea ON ea.author_id = a.id JOIN gf_entries e ON e.id = ea.entry_id AND e.status = 'published' AND e.published_at <= NOW()
                        GROUP BY a.id, a.slug, a.name, a.bio ORDER BY n DESC, a.name LIMIT 8")],
                    default => [],
                };
            }
        }
        return $out;
    }

    /** Categorie con almeno un articolo pubblicato. */
    public static function categories(): array
    {
        return DB::all("SELECT t.slug, t.name, COUNT(e.id) AS n FROM gf_terms t JOIN gf_entry_terms et ON et.term_id = t.id
            JOIN gf_entries e ON e.id = et.entry_id AND e.status = 'published' AND e.published_at <= NOW()
            WHERE t.taxonomy = 'category' GROUP BY t.id, t.slug, t.name ORDER BY t.name");
    }

    /** Articoli pubblicati di una o più categorie (archivio /category/{slug}/, la madre include le sottocategorie). */
    public static function categoryEntries(array $termIds, int $limit, int $offset): array
    {
        $in = implode(',', array_fill(0, count($termIds), '?'));
        return DB::all("SELECT e.*, m.path AS cover_path, m.alt AS cover_alt, m.width AS cover_w, m.height AS cover_h FROM gf_entries e
            LEFT JOIN gf_media m ON m.id = e.cover_media_id
            WHERE e.id IN (SELECT entry_id FROM gf_entry_terms WHERE term_id IN ($in))
            AND e.type = 'post' AND e.status = 'published' AND e.published_at <= NOW() ORDER BY e.published_at DESC LIMIT " . $limit . ' OFFSET ' . $offset, array_values($termIds));
    }

    /** Numero di articoli pubblicati di una o più categorie. */
    public static function categoryCount(array $termIds): int
    {
        $in = implode(',', array_fill(0, count($termIds), '?'));
        return (int) DB::value("SELECT COUNT(*) FROM gf_entries e WHERE e.id IN (SELECT entry_id FROM gf_entry_terms WHERE term_id IN ($in))
            AND e.type = 'post' AND e.status = 'published' AND e.published_at <= NOW()", array_values($termIds));
    }
}
