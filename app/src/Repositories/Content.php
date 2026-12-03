<?php
declare(strict_types=1);

namespace GF\Repositories;

use GF\Core\Database as DB;

final class Content
{
    /** Tipo di voce → prefisso URL (preserva i permalink WordPress). */
    private const ALL_TYPES = [
        'post' => ['base' => 'blog', 'label' => 'Articolo', 'plural' => 'Blog'],
        'portfolio' => ['base' => 'portfolio', 'label' => 'Lavoro', 'plural' => 'Portfolio'],
        'project' => ['base' => 'progetti', 'label' => 'Progetto', 'plural' => 'Progetti'],
        'podcast' => ['base' => 'podcast', 'label' => 'Episodio', 'plural' => 'Podcast'],
        'song' => ['base' => 'brani', 'label' => 'Brano', 'plural' => 'Brani'],
    ];

    /** Tipi attivi per il sito: SITE['types'] (default: post, portfolio, project), o configurazione e moduli con SITE['editions']. */
    public static function types(): array
    {
        $types = \GF\Core\Edition::configurable() ? \GF\Core\Edition::types() : (SITE['types'] ?? ['post', 'portfolio', 'project']);
        return array_intersect_key(self::ALL_TYPES, array_flip($types));
    }

    private const ENTRY_COLS = 'e.*, m.path AS cover_path, m.alt AS cover_alt, m.width AS cover_w, m.height AS cover_h';

    public static function entryUrl(array $entry): string
    {
        return '/' . self::types()[$entry['type']]['base'] . '/' . $entry['slug'] . '/';
    }

    public static function page(string $slug): ?array
    {
        return DB::one("SELECT * FROM gf_pages WHERE slug = ? AND status = 'published'", [$slug]);
    }

    public static function menu(): array
    {
        return DB::all("SELECT slug, title FROM gf_pages WHERE in_menu = 1 AND status = 'published' ORDER BY sort");
    }

    public static function entries(string $type, int $limit = 100, int $offset = 0, bool $featuredFirst = false): array
    {
        $order = $featuredFirst ? 'e.featured DESC, ' : '';
        return DB::all(
            'SELECT ' . self::ENTRY_COLS . " FROM gf_entries e LEFT JOIN gf_media m ON m.id = e.cover_media_id
             WHERE e.type = ? AND e.status = 'published' AND e.published_at <= NOW()
             ORDER BY {$order}e.sort DESC, e.published_at DESC LIMIT " . (int) $limit . ' OFFSET ' . (int) $offset,
            [$type]
        );
    }

    public static function count(string $type): int
    {
        return (int) DB::value("SELECT COUNT(*) FROM gf_entries WHERE type = ? AND status = 'published' AND published_at <= NOW()", [$type]);
    }

    public static function entry(string $type, string $slug): ?array
    {
        return DB::one(
            'SELECT ' . self::ENTRY_COLS . " FROM gf_entries e LEFT JOIN gf_media m ON m.id = e.cover_media_id
             WHERE e.type = ? AND e.slug = ? AND e.status = 'published' AND e.published_at <= NOW()",
            [$type, $slug]
        );
    }

    /** Voce precedente e successiva per la navigazione nel dettaglio. */
    public static function neighbours(array $entry): array
    {
        $sql = 'SELECT type, slug, title FROM gf_entries WHERE type = ? AND status = \'published\' AND published_at <= NOW() AND published_at %s ? ORDER BY published_at %s LIMIT 1';
        return [
            DB::one(sprintf($sql, '<', 'DESC'), [$entry['type'], $entry['published_at']]),
            DB::one(sprintf($sql, '>', 'ASC'), [$entry['type'], $entry['published_at']]),
        ];
    }

    public static function terms(int $entryId): array
    {
        return DB::all('SELECT t.* FROM gf_terms t JOIN gf_entry_terms et ON et.term_id = t.id WHERE et.entry_id = ? ORDER BY t.name', [$entryId]);
    }

    public static function sitemap(): array
    {
        $pages = DB::all("SELECT slug, updated_at FROM gf_pages WHERE status = 'published' AND noindex = 0");
        $entries = DB::all("SELECT type, slug, updated_at FROM gf_entries WHERE status = 'published' AND noindex = 0 AND published_at <= NOW()");
        return [$pages, $entries];
    }

    public static function redirect(string $path): ?array
    {
        return DB::one('SELECT * FROM gf_redirects WHERE source = ?', [$path]);
    }
}
