<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Core\Audit;
use GF\Core\Auth;
use GF\Core\Cache;
use GF\Core\Database as DB;
use GF\Core\HtmlCleaner;
use GF\Core\Response;
use GF\Modules\Authors;

/** Modulo authors: profili autore (amministratori ed editor). Un profilo può esistere senza account nel CMS. */
final class AuthorsController extends Base
{
    public function index(): Response
    {
        if (Auth::isAuthor()) {
            return $this->forbidden();
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $name = strip_tags($this->in('name'));
            if ($name === '') {
                return $this->back('/admin/autori', 'Il nome è obbligatorio.', 'error');
            }
            $id = DB::insert('gf_authors', ['slug' => Authors::uniqueSlug($name), 'name' => mb_substr($name, 0, 190), 'bio' => HtmlCleaner::clean($this->in('bio')) ?: null,
                'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
            Audit::log('author.create', "#$id $name");
            return $this->back('/admin/autori/' . $id, 'Profilo autore creato.');
        }
        return $this->view('authors', ['rows' => Authors::all()], 'Autori');
    }

    public function edit(int $id): Response
    {
        if (Auth::isAuthor()) {
            return $this->forbidden();
        }
        $a = DB::one('SELECT * FROM gf_authors WHERE id = ?', [$id]);
        if (!$a) {
            return (new DashboardController())->notFound();
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if ($this->in('action') === 'delete') {
                DB::run('DELETE FROM gf_authors WHERE id = ?', [$id]);
                Cache::contentChanged();
                Audit::log('author.delete', "#$id {$a['name']}");
                return $this->back('/admin/autori', 'Profilo eliminato (i contenuti restano, senza questo autore).');
            }
            $name = strip_tags($this->in('name'));
            $slug = Base::slugify($this->in('slug') ?: $name);
            if ($name === '' || $slug === '') {
                return $this->back('/admin/autori/' . $id, 'Nome e slug sono obbligatori.', 'error');
            }
            if (DB::value('SELECT id FROM gf_authors WHERE slug = ? AND id <> ?', [$slug, $id])) {
                return $this->back('/admin/autori/' . $id, 'Slug già usato da un altro profilo.', 'error');
            }
            DB::run('UPDATE gf_authors SET name = ?, slug = ?, bio = ?, updated_at = NOW() WHERE id = ?',
                [mb_substr($name, 0, 190), $slug, HtmlCleaner::clean($this->in('bio')) ?: null, $id]);
            if ($slug !== $a['slug']) {
                DB::run('INSERT INTO gf_redirects (source, target, code, created_at) VALUES (?, ?, 301, NOW()) ON DUPLICATE KEY UPDATE target = VALUES(target), code = 301',
                    ['/autori/' . $a['slug'] . '/', '/autori/' . $slug . '/']);
            }
            Cache::contentChanged();
            Audit::log('author.update', "#$id $name");
            return $this->back('/admin/autori/' . $id, 'Salvato.');
        }
        return $this->view('author-form', ['a' => $a, 'count' => (int) DB::value('SELECT COUNT(*) FROM gf_entry_authors WHERE author_id = ?', [$id])], 'Autore: ' . $a['name']);
    }
}
