<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Core\Audit;
use GF\Core\Auth;
use GF\Core\Cache;
use GF\Core\Database as DB;
use GF\Core\HtmlCleaner;
use GF\Core\Response;
use GF\Modules\Supporters;

/** Modulo supporters: schede sostenitore (amministratori ed editor). */
final class SupportersController extends Base
{
    public function index(): Response
    {
        if (Auth::isAuthor()) {
            return $this->forbidden();
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $name = strip_tags($this->in('name'));
            if ($name === '') {
                return $this->back('/admin/sostenitori', 'Il nome è obbligatorio.', 'error');
            }
            $id = DB::insert('gf_supporters', ['slug' => $this->uniqueSlug($name), 'name' => mb_substr($name, 0, 190), 'visible' => 0,
                'sort' => (int) DB::value('SELECT COALESCE(MAX(sort), 0) + 1 FROM gf_supporters'), 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
            Audit::log('supporter.create', "#$id $name");
            return $this->back("/admin/sostenitori/$id", 'Scheda creata (non ancora visibile).');
        }
        $rows = DB::all('SELECT s.*, (SELECT COUNT(*) FROM gf_supporter_entries se WHERE se.supporter_id = s.id) AS linked FROM gf_supporters s ORDER BY s.category IS NULL, s.category, s.sort, s.name');
        return $this->view('supporters', ['rows' => $rows], 'Sostenitori');
    }

    public function edit(int $id): Response
    {
        if (Auth::isAuthor()) {
            return $this->forbidden();
        }
        $s = DB::one('SELECT * FROM gf_supporters WHERE id = ?', [$id]);
        if (!$s) {
            return (new DashboardController())->notFound();
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if ($this->in('action') === 'delete') {
                DB::run('DELETE FROM gf_supporters WHERE id = ?', [$id]);
                Cache::contentChanged();
                Audit::log('supporter.delete', "#$id {$s['name']}");
                return $this->back('/admin/sostenitori', 'Scheda eliminata.');
            }
            $name = strip_tags($this->in('name'));
            $slug = Base::slugify($this->in('slug') ?: $name);
            $web = $this->in('website');
            $logo = (int) $this->in('logo_media_id');
            $errors = [];
            if ($name === '' || $slug === '') {
                $errors[] = 'Nome e slug sono obbligatori.';
            } elseif (DB::value('SELECT id FROM gf_supporters WHERE slug = ? AND id <> ?', [$slug, $id])) {
                $errors[] = 'Slug già usato.';
            }
            if ($web !== '' && !preg_match('#^https?://[^\s"<>]+$#i', $web)) {
                $errors[] = 'Il sito deve iniziare con http:// o https://';
            }
            if ($logo && !DB::value("SELECT id FROM gf_media WHERE id = ? AND mime LIKE 'image/%'", [$logo])) {
                $errors[] = 'Logo inesistente.';
            }
            if ($errors) {
                return $this->back("/admin/sostenitori/$id", implode(' ', $errors), 'error');
            }
            DB::run('UPDATE gf_supporters SET name = ?, slug = ?, category = ?, description = ?, logo_media_id = ?, website = ?, visible = ?, sort = ?, updated_at = NOW() WHERE id = ?', [
                mb_substr($name, 0, 190), $slug, mb_substr(strip_tags($this->in('category')), 0, 100) ?: null, HtmlCleaner::clean($this->in('description')) ?: null,
                $logo ?: null, $web ?: null, isset($_POST['visible']) ? 1 : 0, (int) $this->in('sort'), $id]);
            Supporters::saveEntries($id, array_filter((array) ($_POST['entries'] ?? []), 'is_string'));
            if ($slug !== $s['slug']) {
                DB::run('INSERT INTO gf_redirects (source, target, code, created_at) VALUES (?, ?, 301, NOW()) ON DUPLICATE KEY UPDATE target = VALUES(target), code = 301',
                    ['/sostenitori/' . $s['slug'] . '/', '/sostenitori/' . $slug . '/']);
            }
            Cache::contentChanged();
            Audit::log('supporter.update', "#$id $name");
            return $this->back("/admin/sostenitori/$id", 'Salvato.');
        }
        return $this->view('supporter-form', [
            's' => $s,
            'categories' => Supporters::categories(),
            'images' => DB::all("SELECT id, path, title FROM gf_media WHERE mime LIKE 'image/%' ORDER BY id DESC LIMIT 300"),
            'entries' => DB::all("SELECT id, type, title FROM gf_entries WHERE status IN ('published', 'draft', 'review') ORDER BY published_at DESC LIMIT 300"),
            'linked' => array_map('intval', array_column(DB::all('SELECT entry_id FROM gf_supporter_entries WHERE supporter_id = ?', [$id]), 'entry_id')),
        ], 'Sostenitore: ' . $s['name']);
    }

    private function uniqueSlug(string $name): string
    {
        $base = Base::slugify($name) ?: 'sostenitore';
        $slug = $base;
        for ($i = 2; DB::value('SELECT id FROM gf_supporters WHERE slug = ?', [$slug]); $i++) {
            $slug = "$base-$i";
        }
        return $slug;
    }
}
