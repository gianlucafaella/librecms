<?php
declare(strict_types=1);

namespace GF\Services;

use GF\Controllers\Admin\Base;
use GF\Core\Audit;
use GF\Core\Cache;
use GF\Core\Database as DB;
use GF\Core\HtmlCleaner;
use GF\Modules\Footnotes;
use GF\Modules\Podcast;
use GF\Repositories\Content;

/** Validazione e salvataggio dei contenuti (articoli, lavori, progetti): condiviso da area admin e API. */
final class EntryService
{
    public const FIELDS = ['title', 'slug', 'excerpt', 'body', 'cover_media_id', 'status', 'featured', 'sort', 'seo_title', 'seo_description', 'canonical', 'noindex', 'published_at', 'data'];

    /** Stati ammessi: con il modulo authors c'è anche "review" (inviato in revisione dall'autore). */
    public static function statuses(): array
    {
        return module('authors') ? ['draft', 'review', 'published'] : ['draft', 'published'];
    }

    public static function blank(string $type): array
    {
        return ['id' => null, 'type' => $type, 'title' => '', 'slug' => '', 'excerpt' => '', 'body' => '', 'cover_media_id' => null, 'status' => 'draft',
            'featured' => 0, 'sort' => 0, 'seo_title' => '', 'seo_description' => '', 'canonical' => '', 'noindex' => 0, 'published_at' => date('Y-m-d H:i:s'), 'data' => '{}'];
    }

    /**
     * @param array $in valori normalizzati: stringhe, featured/noindex bool, data = array (client, year, stack, url)
     * @return array{0: array, 1: string[]} riga pronta per il DB ed eventuali errori
     */
    public static function validate(string $type, array $in, array $entry): array
    {
        $errors = [];
        $s = fn (string $k) => trim((string) ($in[$k] ?? ''));
        $title = $s('title');
        $slug = Base::slugify($s('slug') ?: $title);
        $status = in_array($s('status'), self::statuses(), true) ? $s('status') : 'draft';
        $date = $s('published_at');
        $ts = $date !== '' ? strtotime($date) : time();
        $canonical = $s('canonical');
        $cover = (int) ($in['cover_media_id'] ?? 0);

        if ($title === '') {
            $errors[] = 'Il titolo è obbligatorio.';
        }
        if ($slug === '') {
            $errors[] = 'Slug non valido.';
        } elseif (DB::value('SELECT id FROM gf_entries WHERE type = ? AND slug = ? AND id <> ?', [$type, $slug, (int) $entry['id']])) {
            $errors[] = 'Esiste già un contenuto con questo slug.';
        }
        if ($ts === false) {
            $errors[] = 'Data di pubblicazione non valida.';
        }
        if ($canonical !== '' && !preg_match('#^(https?://|/)#', $canonical)) {
            $errors[] = 'Il canonical deve essere un URL assoluto o un percorso che inizia con /.';
        }
        if ($cover > 0 && !DB::value('SELECT id FROM gf_media WHERE id = ?', [$cover])) {
            $errors[] = 'Immagine di copertina inesistente.';
        }
        $data = [];
        $raw = is_array($in['data'] ?? null) ? $in['data'] : [];
        foreach (['client', 'year', 'stack', 'url'] as $k) {
            $v = $raw[$k] ?? '';
            if ($k === 'stack') {
                $list = array_values(array_filter(array_map(fn ($x) => trim(strip_tags((string) $x)), is_array($v) ? $v : explode(',', (string) $v)), 'strlen'));
                if ($list) {
                    $data[$k] = $list;
                }
            } elseif (is_scalar($v) && ($v = trim(strip_tags((string) $v))) !== '') {
                $data[$k] = $v;
            }
        }
        if (isset($data['url']) && !preg_match('#^https?://#', $data['url'])) {
            $errors[] = 'Il link del progetto deve iniziare con http:// o https://';
        }

        if (($type === 'podcast' && module('podcast')) || ($type === 'song' && module('music'))) {
            [$episode, $epErrors] = Podcast::fromInput($raw);
            $data += $episode;
            $errors = array_merge($errors, $epErrors);
        }
        $body = HtmlCleaner::clean((string) ($in['body'] ?? ''));
        if (module('footnotes')) {
            // Note e bibliografia: le note senza segnaposto nel corpo vengono scartate.
            $fn = Footnotes::fromInput($raw);
            $used = Footnotes::order($body);
            $fn['notes'] = array_values(array_filter($fn['notes'] ?? [], fn ($n) => in_array($n['id'], $used, true)));
            $data += array_filter($fn);
        }

        return [[
            'title' => strip_tags($title),
            'slug' => $slug,
            'excerpt' => strip_tags($s('excerpt')) ?: null,
            'body' => $body,
            'cover_media_id' => $cover > 0 ? $cover : null,
            'status' => $status,
            'featured' => !empty($in['featured']) ? 1 : 0,
            'sort' => (int) ($in['sort'] ?? 0),
            'seo_title' => strip_tags($s('seo_title')) ?: null,
            'seo_description' => mb_substr(strip_tags($s('seo_description')), 0, 320) ?: null,
            'canonical' => $canonical ?: null,
            'noindex' => !empty($in['noindex']) ? 1 : 0,
            'published_at' => date('Y-m-d H:i:s', $ts ?: time()),
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ], $errors];
    }

    /** Salva (con revisione dello stato precedente e redirect 301 se cambia lo slug). $tags null = tag invariati. */
    public static function save(string $type, array $old, array $row, ?string $tags, int $userId, string $via = ''): int
    {
        $pdo = DB::pdo();
        $pdo->beginTransaction();
        try {
            $now = date('Y-m-d H:i:s');
            if ($old['id']) {
                DB::insert('gf_revisions', ['entity' => 'entry', 'entity_id' => $old['id'], 'data' => json_encode(array_intersect_key($old, array_flip(self::FIELDS)), JSON_UNESCAPED_UNICODE), 'user_id' => $userId ?: null, 'created_at' => $now]);
                $sets = implode(', ', array_map(fn ($k) => "`$k` = ?", array_keys($row)));
                DB::run("UPDATE gf_entries SET $sets, updated_at = ? WHERE id = ?", [...array_values($row), $now, $old['id']]);
                $id = (int) $old['id'];
                if (isset($row['slug']) && $old['slug'] !== $row['slug'] && $old['status'] === 'published') {
                    $base = '/' . Content::types()[$type]['base'] . '/';
                    DB::run('INSERT INTO gf_redirects (source, target, code, created_at) VALUES (?, ?, 301, NOW()) ON DUPLICATE KEY UPDATE target = VALUES(target), code = 301', [$base . $old['slug'] . '/', $base . $row['slug'] . '/']);
                    DB::run('DELETE FROM gf_redirects WHERE source = ?', [$base . $row['slug'] . '/']);
                }
            } else {
                $id = DB::insert('gf_entries', $row + ['type' => $type, 'created_at' => $now, 'updated_at' => $now]);
            }
            if ($tags !== null) {
                self::saveTags($id, $tags);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        Cache::contentChanged();
        Audit::log($old['id'] ? 'entry.update' : 'entry.create', "$type #$id " . ($row['title'] ?? $old['title']) . $via, $userId);
        return $id;
    }

    private static function saveTags(int $id, string $csv): void
    {
        DB::run("DELETE et FROM gf_entry_terms et JOIN gf_terms t ON t.id = et.term_id WHERE et.entry_id = ? AND t.taxonomy = 'tag'", [$id]);
        foreach (array_unique(array_filter(array_map('trim', explode(',', strip_tags($csv))))) as $name) {
            $slug = Base::slugify($name);
            if ($slug === '') {
                continue;
            }
            DB::run("INSERT IGNORE INTO gf_terms (taxonomy, slug, name) VALUES ('tag', ?, ?)", [$slug, mb_substr($name, 0, 190)]);
            DB::run("INSERT IGNORE INTO gf_entry_terms (entry_id, term_id) SELECT ?, id FROM gf_terms WHERE taxonomy = 'tag' AND slug = ?", [$id, $slug]);
        }
    }

    public static function tags(int $id): array
    {
        return array_column(DB::all("SELECT t.name FROM gf_terms t JOIN gf_entry_terms et ON et.term_id = t.id WHERE et.entry_id = ? AND t.taxonomy = 'tag' ORDER BY t.name", [$id]), 'name');
    }

    /** Ripristina una revisione: lo slug attuale resta invariato per non rompere gli URL. */
    public static function restore(string $type, array $entry, array $rev, int $userId, string $via = ''): void
    {
        $data = array_intersect_key(json_data($rev['data']), array_flip(self::FIELDS));
        $data['slug'] = $entry['slug'];
        self::save($type, $entry, $data + ['title' => $entry['title'], 'status' => $entry['status']], null, $userId, $via);
    }

    /** Eliminazione definitiva; se era pubblicato, l'URL risponde 410. */
    public static function delete(string $type, array $e, int $userId, string $via = ''): void
    {
        DB::run('DELETE FROM gf_entries WHERE id = ?', [$e['id']]);
        DB::run("DELETE FROM gf_revisions WHERE entity = 'entry' AND entity_id = ?", [$e['id']]);
        if ($e['status'] === 'published') {
            DB::run('INSERT IGNORE INTO gf_redirects (source, target, code, created_at) VALUES (?, NULL, 410, NOW())', ['/' . Content::types()[$type]['base'] . '/' . $e['slug'] . '/']);
        }
        Cache::contentChanged();
        Audit::log('entry.delete', "$type #{$e['id']} {$e['title']}$via", $userId);
    }
}
