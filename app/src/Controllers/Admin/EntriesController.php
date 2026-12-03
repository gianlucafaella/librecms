<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Controllers\SiteController;
use GF\Core\Auth;
use GF\Core\Database as DB;
use GF\Core\Response;
use GF\Modules\Audio;
use GF\Modules\Authors;
use GF\Modules\Categories;
use GF\Repositories\Content;
use GF\Services\EntryService;

final class EntriesController extends Base
{
    private function valid(string $type): bool
    {
        return isset(Content::types()[$type]);
    }

    /** Ruolo Autore: accesso solo ai propri contenuti non ancora pubblicati (o a un nuovo contenuto). */
    private function denied(?array $entry): bool
    {
        if (!Auth::isAuthor()) {
            return false;
        }
        return $entry !== null && ($entry['status'] === 'published' || !Authors::owns(Auth::id(), (int) $entry['id']));
    }

    public function index(string $type): Response
    {
        if (!$this->valid($type)) {
            return (new DashboardController())->notFound();
        }
        $q = trim((string) ($_GET['q'] ?? ''));
        $rows = DB::all('SELECT e.id, e.slug, e.title, e.status, e.featured, e.published_at, e.updated_at, m.path AS cover
            FROM gf_entries e LEFT JOIN gf_media m ON m.id = e.cover_media_id
            WHERE e.type = ?' . ($q !== '' ? ' AND e.title LIKE ?' : '')
            . (Auth::isAuthor() ? ' AND e.id IN (SELECT ea.entry_id FROM gf_entry_authors ea JOIN gf_authors a ON a.id = ea.author_id WHERE a.user_id = ' . Auth::id() . ')' : '')
            . ' ORDER BY e.published_at DESC', $q !== '' ? [$type, '%' . $q . '%'] : [$type]);
        return $this->view('entries', ['type' => $type, 'info' => Content::types()[$type], 'rows' => $rows, 'q' => $q], Content::types()[$type]['plural']);
    }

    public function edit(string $type, ?int $id): Response
    {
        if (!$this->valid($type)) {
            return (new DashboardController())->notFound();
        }
        $entry = $id ? DB::one('SELECT * FROM gf_entries WHERE id = ? AND type = ?', [$id, $type]) : null;
        if ($id && !$entry) {
            return (new DashboardController())->notFound();
        }
        if ($this->denied($entry)) {
            return $this->forbidden();
        }
        $entry ??= EntryService::blank($type);
        $errors = [];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $in = array_merge(array_intersect_key($_POST, array_flip(EntryService::FIELDS)), [
                'featured' => isset($_POST['featured']),
                'noindex' => isset($_POST['noindex']),
                'data' => ['client' => $this->in('data_client'), 'year' => $this->in('data_year'), 'stack' => $this->in('data_stack'), 'url' => $this->in('data_url')]
                    + (($type === 'podcast' && module('podcast')) || ($type === 'song' && module('music')) ? ['audio' => $this->in('data_audio'), 'duration' => $this->in('data_duration'), 'episode' => $this->in('data_episode'),
                        'season' => $this->in('data_season'), 'explicit' => isset($_POST['data_explicit'])] : [])
                    + (module('footnotes') ? ['notes' => (array) ($_POST['notes'] ?? []), 'refs' => (array) ($_POST['refs'] ?? [])] : []),
            ]);
            [$row, $errors] = EntryService::validate($type, $in, $entry);
            if (Auth::isAuthor() && $row['status'] === 'published') {
                $row['status'] = 'review'; // l'autore non pubblica: invia in revisione
            }
            if (!$errors) {
                $id = EntryService::save($type, $entry, $row, isset($_POST['tags']) ? $this->in('tags') : null, Auth::id());
                if (module('authors')) {
                    $ids = array_filter((array) ($_POST['authors'] ?? []), 'is_string');
                    if (Auth::isAuthor()) {
                        array_unshift($ids, (string) Authors::ensureProfile(Auth::id(), (string) Auth::user()['display_name']));
                    }
                    Authors::saveForEntry($id, $ids);
                }
                if (($tax = $this->audioTax($type)) && isset($_POST['audio_terms_sent'])) {
                    $ids = array_filter((array) ($_POST['audio_terms'] ?? []), 'is_string');
                    Audio::saveForEntry($id, $tax, $tax === 'series' ? array_slice($ids, 0, 1) : $ids);
                }
                if ($type === 'post' && module('homesections') && isset($_POST['categories_sent'])) {
                    Categories::saveForEntry($id, array_filter((array) ($_POST['categories'] ?? []), 'is_string'));
                }
                return $this->back('/admin/contenuti/' . $type . '/' . $id, 'Salvato.' . ($row['status'] === 'published' && strtotime($row['published_at']) > time() ? ' Pubblicazione programmata.' : ''));
            }
            $entry = array_merge($entry, $row);
        }

        return $this->view('entry-form', [
            'type' => $type,
            'info' => Content::types()[$type],
            'e' => $entry,
            'd' => json_data($entry['data']),
            'tags' => $entry['id'] ? implode(', ', EntryService::tags((int) $entry['id'])) : '',
            'media' => DB::all("SELECT id, path, alt FROM gf_media WHERE mime LIKE 'image/%' ORDER BY id DESC"),
            'audioTax' => $this->audioTax($type),
            'audioTerms' => ($tax = $this->audioTax($type)) ? Audio::all($tax) : [],
            'entryAudioTerms' => $tax && $entry['id'] ? Audio::forEntry((int) $entry['id'], $tax) : [],
            'audioFiles' => in_array($type, ['podcast', 'song'], true) ? DB::all("SELECT path, title FROM gf_media WHERE mime LIKE 'audio/%' ORDER BY id DESC") : [],
            'authors' => module('authors') ? Authors::all() : [],
            'entryAuthors' => module('authors') && $entry['id'] ? array_column(Authors::forEntry((int) $entry['id']), 'id') : [],
            'categories' => $type === 'post' && module('homesections') ? Categories::all() : [],
            'entryCategories' => $entry['id'] && module('homesections') ? Categories::forEntry((int) $entry['id']) : [],
            'revisions' => $entry['id'] ? DB::all("SELECT r.id, r.created_at, u.display_name FROM gf_revisions r LEFT JOIN gf_users u ON u.id = r.user_id WHERE r.entity = 'entry' AND r.entity_id = ? ORDER BY r.id DESC LIMIT 15", [$entry['id']]) : [],
            'errors' => $errors,
        ], ($entry['id'] ? 'Modifica ' : 'Nuovo ') . mb_strtolower(Content::types()[$type]['label']));
    }

    /** Serie per gli episodi, artisti per i brani (moduli podcast e music). */
    private function audioTax(string $type): ?string
    {
        foreach (Audio::active() as $tax => $t) {
            if ($t['type'] === $type) {
                return $tax;
            }
        }
        return null;
    }

    public function delete(string $type, int $id): Response
    {
        $e = DB::one('SELECT id, title, slug, status FROM gf_entries WHERE id = ? AND type = ?', [$id, $type]);
        if (!$e) {
            return (new DashboardController())->notFound();
        }
        if ($this->denied($e)) {
            return $this->forbidden();
        }
        EntryService::delete($type, $e, Auth::id());
        return $this->back('/admin/contenuti/' . $type, 'Contenuto eliminato.');
    }

    public function restore(string $type, int $id): Response
    {
        $rev = DB::one("SELECT * FROM gf_revisions WHERE id = ? AND entity = 'entry' AND entity_id = ?", [(int) ($_POST['revision'] ?? 0), $id]);
        $entry = DB::one('SELECT * FROM gf_entries WHERE id = ? AND type = ?', [$id, $type]);
        if (!$rev || !$entry) {
            return (new DashboardController())->notFound();
        }
        if ($this->denied($entry)) {
            return $this->forbidden();
        }
        EntryService::restore($type, $entry, $rev, Auth::id());
        return $this->back('/admin/contenuti/' . $type . '/' . $id, 'Revisione del ' . format_date($rev['created_at']) . ' ripristinata.');
    }

    public function preview(string $type, int $id): Response
    {
        $entry = DB::one('SELECT e.*, m.path AS cover_path, m.alt AS cover_alt, m.width AS cover_w, m.height AS cover_h FROM gf_entries e LEFT JOIN gf_media m ON m.id = e.cover_media_id WHERE e.id = ? AND e.type = ?', [$id, $type]);
        if ($entry && $this->denied($entry) && !(Auth::isAuthor() && $entry['status'] === 'published' && Authors::owns(Auth::id(), $id))) {
            return $this->forbidden();
        }
        return $entry ? (new SiteController())->renderEntry($entry, true) : (new DashboardController())->notFound();
    }
}
