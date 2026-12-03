<?php
declare(strict_types=1);

namespace GF\Modules;

use GF\Core\Database as DB;

/**
 * Modulo supporters: schede sostenitore con pagina dedicata, raggruppate per categoria di attività.
 * Niente banner né tracciamento: solo un riquadro discreto sui contenuti collegati e link con rel="sponsored".
 */
final class Supporters
{
    private const COLS = 's.*, m.path AS logo_path, m.alt AS logo_alt';
    private const JOIN = 'gf_supporters s LEFT JOIN gf_media m ON m.id = s.logo_media_id';

    /** Visibili, per categoria e ordine. */
    public static function visible(): array
    {
        return DB::all('SELECT ' . self::COLS . ' FROM ' . self::JOIN . ' WHERE s.visible = 1 ORDER BY s.category IS NULL, s.category, s.sort, s.name');
    }

    public static function bySlug(string $slug): ?array
    {
        return DB::one('SELECT ' . self::COLS . ' FROM ' . self::JOIN . ' WHERE s.slug = ? AND s.visible = 1', [$slug]);
    }

    /** Sostenitori visibili collegati a un contenuto. */
    public static function forEntry(int $entryId): array
    {
        return DB::all('SELECT ' . self::COLS . ' FROM ' . self::JOIN . ' JOIN gf_supporter_entries se ON se.supporter_id = s.id
            WHERE se.entry_id = ? AND s.visible = 1 ORDER BY s.sort, s.name', [$entryId]);
    }

    /** Contenuti pubblicati collegati a un sostenitore. */
    public static function entries(int $supporterId): array
    {
        return DB::all("SELECT e.* FROM gf_entries e JOIN gf_supporter_entries se ON se.entry_id = e.id
            WHERE se.supporter_id = ? AND e.status = 'published' AND e.published_at <= NOW() ORDER BY e.published_at DESC", [$supporterId]);
    }

    public static function categories(): array
    {
        return array_column(DB::all('SELECT DISTINCT category FROM gf_supporters WHERE category IS NOT NULL ORDER BY category'), 'category');
    }

    /** Nomi dei donatori che hanno scelto di comparire (modulo stripe), senza importi. */
    public static function donors(): array
    {
        if (!module('stripe')) {
            return [];
        }
        return array_column(DB::all("SELECT public_name, MIN(created_at) AS first FROM gf_donations WHERE status = 'paid' AND livemode = 1 AND public_name IS NOT NULL AND public_name <> ''
            GROUP BY public_name ORDER BY first"), 'public_name');
    }

    public static function saveEntries(int $supporterId, array $entryIds): void
    {
        DB::run('DELETE FROM gf_supporter_entries WHERE supporter_id = ?', [$supporterId]);
        $ids = array_values(array_unique(array_filter(array_map('intval', $entryIds))));
        if ($ids) {
            DB::run('INSERT IGNORE INTO gf_supporter_entries (supporter_id, entry_id) SELECT ?, id FROM gf_entries WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', [$supporterId, ...$ids]);
        }
    }
}
