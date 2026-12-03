<?php
declare(strict_types=1);

namespace GF\Modules;

use GF\Controllers\Admin\Base;
use GF\Core\Database as DB;

/**
 * Modulo authors: profili autore (con o senza account), autori multipli ordinati per contenuto
 * e regole del ruolo Autore (solo i propri contenuti, nessuna pubblicazione diretta).
 */
final class Authors
{
    public const MAX_PER_ENTRY = 6;

    public static function all(): array
    {
        return DB::all('SELECT a.*, u.email AS user_email FROM gf_authors a LEFT JOIN gf_users u ON u.id = a.user_id ORDER BY a.name');
    }

    public static function bySlug(string $slug): ?array
    {
        return DB::one('SELECT * FROM gf_authors WHERE slug = ?', [$slug]);
    }

    /** Autori di un contenuto, nell'ordine scelto. */
    public static function forEntry(int $entryId): array
    {
        return DB::all('SELECT a.* FROM gf_authors a JOIN gf_entry_authors ea ON ea.author_id = a.id WHERE ea.entry_id = ? ORDER BY ea.position, a.name', [$entryId]);
    }

    public static function profileIdForUser(int $userId): ?int
    {
        $id = DB::value('SELECT id FROM gf_authors WHERE user_id = ?', [$userId]);
        return $id ? (int) $id : null;
    }

    /** Profilo collegato all'account (creato se manca): ogni utente con ruolo Autore ne ha uno. */
    public static function ensureProfile(int $userId, string $name): int
    {
        if ($id = self::profileIdForUser($userId)) {
            return $id;
        }
        return DB::insert('gf_authors', ['slug' => self::uniqueSlug($name), 'name' => $name, 'user_id' => $userId,
            'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
    }

    public static function uniqueSlug(string $name, int $exceptId = 0): string
    {
        $base = Base::slugify($name) ?: 'autore';
        $slug = $base;
        for ($i = 2; DB::value('SELECT id FROM gf_authors WHERE slug = ? AND id <> ?', [$slug, $exceptId]); $i++) {
            $slug = $base . '-' . $i;
        }
        return $slug;
    }

    /** Salva l'elenco ordinato (id validi, senza duplicati). */
    public static function saveForEntry(int $entryId, array $authorIds): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $authorIds))));
        $valid = $ids ? array_map('intval', array_column(DB::all('SELECT id FROM gf_authors WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids), 'id')) : [];
        DB::run('DELETE FROM gf_entry_authors WHERE entry_id = ?', [$entryId]);
        $pos = 0;
        foreach ($ids as $id) {
            if (in_array($id, $valid, true) && $pos < self::MAX_PER_ENTRY) {
                DB::insert('gf_entry_authors', ['entry_id' => $entryId, 'author_id' => $id, 'position' => $pos++]);
            }
        }
    }

    /** Il contenuto appartiene all'utente (tramite il suo profilo autore)? */
    public static function owns(int $userId, int $entryId): bool
    {
        return (bool) DB::value('SELECT 1 FROM gf_entry_authors ea JOIN gf_authors a ON a.id = ea.author_id WHERE ea.entry_id = ? AND a.user_id = ?', [$entryId, $userId]);
    }

    /** Contenuti pubblicati di un autore (pagina pubblica). */
    public static function publishedEntries(int $authorId): array
    {
        return DB::all("SELECT e.* FROM gf_entries e JOIN gf_entry_authors ea ON ea.entry_id = e.id
            WHERE ea.author_id = ? AND e.status = 'published' AND e.published_at <= NOW() ORDER BY e.published_at DESC", [$authorId]);
    }

    /** Dati schema.org Person per JSON-LD. */
    public static function person(array $a): array
    {
        return ['@type' => 'Person', 'name' => $a['name'], 'url' => url('/autori/' . $a['slug'] . '/')];
    }
}
