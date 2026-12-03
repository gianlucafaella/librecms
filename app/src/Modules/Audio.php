<?php
declare(strict_types=1);

namespace GF\Modules;

use GF\Controllers\Admin\Base;
use GF\Core\Database as DB;
use GF\Repositories\Content;

/**
 * Catalogo audio: serie dei podcast (modulo podcast) e artisti delle canzoni (modulo music).
 * Serie e artisti sono voci di gf_terms (taxonomy series / artist, con descrizione e immagine) collegate
 * a episodi (tipo podcast) e brani (tipo song) con gf_entry_terms. Audio e durata stanno in entries.data,
 * con la stessa validazione degli episodi (Podcast::fromInput).
 */
final class Audio
{
    public const TAX = [
        'series' => ['module' => 'podcast', 'type' => 'podcast', 'label' => 'Serie', 'plural' => 'Serie', 'base' => 'serie', 'admin' => 'serie'],
        'artist' => ['module' => 'music', 'type' => 'song', 'label' => 'Artista', 'plural' => 'Artisti', 'base' => 'artisti', 'admin' => 'artisti'],
    ];

    /** Tassonomie dei moduli attivi. */
    public static function active(): array
    {
        // Catalogo di serie e artisti: solo LibreCMS (i profili esistenti mantengono il loro podcast com'era).
        return \GF\Core\Edition::configurable() ? array_filter(self::TAX, fn ($t) => module($t['module'])) : [];
    }

    /** Tutte le voci con copertina e numero di contenuti pubblicati. */
    public static function all(string $tax): array
    {
        return DB::all("SELECT t.id, t.slug, t.name, t.description, t.cover_media_id, m.path AS cover_path,
                (SELECT COUNT(*) FROM gf_entry_terms et JOIN gf_entries e ON e.id = et.entry_id
                 WHERE et.term_id = t.id AND e.status = 'published' AND e.published_at <= NOW()) AS n
            FROM gf_terms t LEFT JOIN gf_media m ON m.id = t.cover_media_id WHERE t.taxonomy = ? ORDER BY t.name", [$tax]);
    }

    public static function find(string $tax, int $id): ?array
    {
        return DB::one('SELECT * FROM gf_terms WHERE id = ? AND taxonomy = ?', [$id, $tax]);
    }

    public static function bySlug(string $tax, string $slug): ?array
    {
        return DB::one('SELECT t.*, m.path AS cover_path FROM gf_terms t LEFT JOIN gf_media m ON m.id = t.cover_media_id WHERE t.taxonomy = ? AND t.slug = ?', [$tax, $slug]);
    }

    /** Crea o modifica. @return array{0: ?int, 1: list<string>} */
    public static function save(string $tax, ?int $id, array $in): array
    {
        $name = trim(strip_tags((string) ($in['name'] ?? '')));
        $slug = Base::slugify((string) ($in['slug'] ?? '') !== '' ? (string) $in['slug'] : $name);
        $desc = trim(strip_tags((string) ($in['description'] ?? '')));
        $cover = (int) ($in['cover_media_id'] ?? 0);
        $errors = [];
        if ($name === '') {
            $errors[] = 'Il nome è obbligatorio.';
        }
        if ($slug === '') {
            $errors[] = 'L’indirizzo non è valido.';
        } elseif (DB::value('SELECT id FROM gf_terms WHERE taxonomy = ? AND slug = ? AND id <> ?', [$tax, $slug, (int) $id])) {
            $errors[] = 'Esiste già una voce con l’indirizzo «' . $slug . '».';
        }
        if ($cover && !DB::value("SELECT id FROM gf_media WHERE id = ? AND mime LIKE 'image/%'", [$cover])) {
            $errors[] = 'Immagine inesistente.';
        }
        if ($errors) {
            return [null, $errors];
        }
        $row = [mb_substr($name, 0, 190), $slug, mb_substr($desc, 0, 5000) ?: null, $cover ?: null];
        if ($id) {
            DB::run('UPDATE gf_terms SET name = ?, slug = ?, description = ?, cover_media_id = ? WHERE id = ? AND taxonomy = ?', [...$row, $id, $tax]);
            return [$id, []];
        }
        DB::run('INSERT INTO gf_terms (name, slug, description, cover_media_id, taxonomy) VALUES (?, ?, ?, ?, ?)', [...$row, $tax]);
        return [(int) DB::pdo()->lastInsertId(), []];
    }

    /** Elimina la voce: episodi e brani restano, perdono solo il collegamento. */
    public static function delete(string $tax, int $id): void
    {
        DB::run('DELETE FROM gf_terms WHERE id = ? AND taxonomy = ?', [$id, $tax]);
    }

    /** @return list<int> */
    public static function forEntry(int $entryId, string $tax): array
    {
        return array_map('intval', array_column(DB::all('SELECT t.id FROM gf_terms t JOIN gf_entry_terms et ON et.term_id = t.id WHERE et.entry_id = ? AND t.taxonomy = ?', [$entryId, $tax]), 'id'));
    }

    public static function saveForEntry(int $entryId, string $tax, array $ids): void
    {
        DB::run('DELETE et FROM gf_entry_terms et JOIN gf_terms t ON t.id = et.term_id WHERE et.entry_id = ? AND t.taxonomy = ?', [$entryId, $tax]);
        foreach (array_unique(array_map('intval', $ids)) as $tid) {
            DB::run('INSERT IGNORE INTO gf_entry_terms (entry_id, term_id) SELECT ?, id FROM gf_terms WHERE id = ? AND taxonomy = ?', [$entryId, $tid, $tax]);
        }
    }

    /** Voci (serie o artisti) di un elenco di contenuti, raggruppate per id del contenuto. */
    public static function termsFor(array $entryIds, string $tax): array
    {
        if (!$entryIds) {
            return [];
        }
        $in = implode(',', array_map('intval', $entryIds));
        $out = [];
        foreach (DB::all("SELECT et.entry_id, t.id, t.slug, t.name FROM gf_entry_terms et JOIN gf_terms t ON t.id = et.term_id
            WHERE t.taxonomy = ? AND et.entry_id IN ($in) ORDER BY t.name", [$tax]) as $r) {
            $out[(int) $r['entry_id']][] = $r;
        }
        return $out;
    }

    /** Contenuti pubblicati di una serie o di un artista (episodi in ordine di uscita, dal più recente). */
    public static function entries(int $termId, int $limit = 200): array
    {
        return DB::all("SELECT e.*, m.path AS cover_path, m.alt AS cover_alt, m.width AS cover_w, m.height AS cover_h FROM gf_entries e
            JOIN gf_entry_terms et ON et.entry_id = e.id LEFT JOIN gf_media m ON m.id = e.cover_media_id
            WHERE et.term_id = ? AND e.status = 'published' AND e.published_at <= NOW()
            ORDER BY e.published_at DESC LIMIT " . (int) $limit, [$termId]);
    }

    /**
     * Dati per il player (attributo data-track): solo contenuti con audio. La copertina è quella del contenuto,
     * altrimenti quella della serie o dell'artista.
     */
    public static function tracks(array $entries): array
    {
        $ids = array_map(fn ($e) => (int) $e['id'], $entries);
        $series = module('podcast') ? self::termsFor($ids, 'series') : [];
        $artists = module('music') ? self::termsFor($ids, 'artist') : [];
        $covers = [];
        foreach ([$series, $artists] as $byEntry) {
            foreach ($byEntry as $list) {
                foreach ($list as $t) {
                    $covers[(int) $t['id']] = null;
                }
            }
        }
        if ($covers) {
            foreach (DB::all('SELECT t.id, m.path FROM gf_terms t JOIN gf_media m ON m.id = t.cover_media_id WHERE t.id IN (' . implode(',', array_keys($covers)) . ')') as $r) {
                $covers[(int) $r['id']] = $r['path'];
            }
        }
        $out = [];
        foreach ($entries as $e) {
            $d = json_data($e['data']);
            if (empty($d['audio'])) {
                continue;
            }
            $terms = $e['type'] === 'song' ? ($artists[(int) $e['id']] ?? []) : ($series[(int) $e['id']] ?? []);
            $cover = $e['cover_path'] ?? null;
            foreach ($terms as $t) {
                $cover ??= $covers[(int) $t['id']] ?? null;
            }
            $out[(int) $e['id']] = [
                'id' => (int) $e['id'],
                'src' => $d['audio'],
                'title' => $e['title'],
                'by' => implode(', ', array_column($terms, 'name')),
                'cover' => $cover ? '/media/' . $cover : '',
                'url' => Content::entryUrl($e),
                'duration' => $d['duration'] ?? '',
            ];
        }
        return $out;
    }

    /** JSON per l'attributo data-track (escape con e() nella vista). */
    public static function json(array $track): string
    {
        return (string) json_encode($track, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Ricerca nel catalogo pubblicato: contenuti dei tipi attivi, serie e artisti. */
    public static function search(string $q, int $limit = 50): array
    {
        $q = mb_substr(trim($q), 0, 100);
        if (mb_strlen($q) < 2) {
            return ['entries' => [], 'terms' => []];
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $types = array_keys(Content::types());
        $in = implode(',', array_fill(0, count($types), '?'));
        $entries = $types ? DB::all("SELECT e.*, m.path AS cover_path, m.alt AS cover_alt, m.width AS cover_w, m.height AS cover_h FROM gf_entries e
            LEFT JOIN gf_media m ON m.id = e.cover_media_id
            WHERE e.type IN ($in) AND e.status = 'published' AND e.published_at <= NOW() AND e.noindex = 0
              AND (e.title LIKE ? OR e.excerpt LIKE ? OR e.id IN (SELECT et.entry_id FROM gf_entry_terms et JOIN gf_terms t ON t.id = et.term_id WHERE t.name LIKE ?))
            ORDER BY (e.title LIKE ?) DESC, e.published_at DESC LIMIT " . (int) $limit, [...$types, $like, $like, $like, $like]) : [];
        $taxes = array_keys(self::active());
        $terms = $taxes ? DB::all('SELECT t.taxonomy, t.slug, t.name, t.description, m.path AS cover_path FROM gf_terms t LEFT JOIN gf_media m ON m.id = t.cover_media_id
            WHERE t.taxonomy IN (' . implode(',', array_fill(0, count($taxes), '?')) . ') AND t.name LIKE ? ORDER BY t.name LIMIT 20', [...$taxes, $like]) : [];
        return ['entries' => $entries, 'terms' => $terms];
    }
}
