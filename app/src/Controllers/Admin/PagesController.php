<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Admin\StructuredForm;
use GF\Builder\Builder;
use GF\Modules\HomeSections;
use GF\Repositories\Settings;
use GF\Controllers\SiteController;
use GF\Core\Audit;
use GF\Core\Auth;
use GF\Core\Cache;
use GF\Core\Database as DB;
use GF\Core\Response;
use GF\Services\PageService;

final class PagesController extends Base
{
    /** Pagine di contenuto libero create dall'utente: solo queste si possono eliminare. */
    private const PROTECTED = ['privacy-policy', 'cookie-policy'];

    public function index(): Response
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $title = strip_tags($this->in('title')) ?: 'Nuova pagina';
            $slug = self::slugify($title) ?: 'pagina';
            for ($base = $slug, $n = 2; DB::value('SELECT id FROM gf_pages WHERE slug = ?', [$slug]) || in_array($slug, PageService::SYSTEM, true); $n++) {
                $slug = "$base-$n";
            }
            $now = date('Y-m-d H:i:s');
            $id = DB::insert('gf_pages', ['slug' => $slug, 'title' => $title, 'template' => 'page', 'body' => '', 'data' => '[]', 'status' => 'draft',
                'sort' => (int) DB::value('SELECT COALESCE(MAX(sort), 0) + 10 FROM gf_pages'), 'created_at' => $now, 'updated_at' => $now]);
            Audit::log('page.create', "#$id $title");
            return $this->back('/admin/pagine/' . $id, 'Pagina creata come bozza: scrivi il contenuto e pubblicala. Per mostrarla nel menu aggiungila in Menu.');
        }
        return $this->view('pages', ['rows' => DB::all('SELECT id, slug, title, template, status, in_menu, sort, updated_at FROM gf_pages ORDER BY sort, title')], 'Pagine');
    }

    public function edit(int $id): Response
    {
        $page = DB::one('SELECT * FROM gf_pages WHERE id = ?', [$id]);
        if (!$page) {
            return (new DashboardController())->notFound();
        }
        $errors = [];
        $deletable = self::deletable($page);
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])) {
            if (!$deletable) {
                return $this->back('/admin/pagine/' . $id, 'Questa pagina non si può eliminare.', 'error');
            }
            DB::run('DELETE FROM gf_pages WHERE id = ?', [$id]);
            Cache::contentChanged();
            Audit::log('page.delete', "#$id {$page['title']}");
            return $this->back('/admin/pagine', 'Pagina eliminata. Se era nel menu, togli la voce in Menu.');
        }
        // Builder (LibreCMS, pagine semplici): mode e builder vivono in data ma fuori dal form strutturato.
        $builderOn = $page['template'] === 'page' && \GF\Core\Edition::configurable();
        $stored = json_data($page['data']);
        $builderData = array_intersect_key($stored, ['mode' => 1, 'builder' => 1]);
        $plain = array_diff_key($stored, $builderData);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if ($builderOn) {
                $builderData = [
                    'mode' => ($_POST['mode'] ?? '') === 'builder' ? 'builder' : 'classic',
                    'builder' => Builder::sanitize(json_decode(is_string($_POST['builder'] ?? null) ? $_POST['builder'] : '[]', true)),
                ];
            }
            $in = array_merge(array_intersect_key($_POST, array_flip(['title', 'slug', 'body', 'status', 'sort', 'seo_title', 'seo_description', 'canonical'])), [
                'in_menu' => isset($_POST['in_menu']),
                'noindex' => isset($_POST['noindex']),
                'data' => StructuredForm::parse($_POST['data'] ?? [], $plain) + $builderData,
            ]);
            [$row, $errors] = PageService::validate($page, $in);
            if (!$errors) {
                if ($page['slug'] === 'home' && module('homesections')) {
                    Settings::set('home_sections', HomeSections::fromInput($_POST['sections'] ?? []));
                }
                PageService::save($page, $row, Auth::id());
                return $this->back('/admin/pagine/' . $id, 'Pagina salvata.');
            }
            $page = array_merge($page, $row);
        }
        return $this->view('page-form', [
            'p' => $page,
            'form' => StructuredForm::render($plain),
            'builder' => $builderOn ? [
                'mode' => $builderData['mode'] ?? 'classic',
                'json' => json_encode($builderData['builder'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP),
                'schema' => json_encode(Builder::schema() + ['media' => array_map(fn ($p) => '/media/' . $p, array_column(DB::all("SELECT path FROM gf_media WHERE mime LIKE 'image/%' ORDER BY id DESC LIMIT 500"), 'path'))],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP),
            ] : null,
            'system' => in_array($page['slug'], PageService::SYSTEM, true),
            'hasBody' => $page['template'] === 'page',
            'sections' => $page['slug'] === 'home' && module('homesections') ? HomeSections::config() : [],
            'deletable' => $deletable,
            'errors' => $errors,
        ], 'Modifica pagina: ' . $page['title']);
    }

    private static function deletable(array $page): bool
    {
        return $page['template'] === 'page' && !in_array($page['slug'], [...PageService::SYSTEM, ...self::PROTECTED], true);
    }

    public function preview(int $id): Response
    {
        $page = DB::one('SELECT * FROM gf_pages WHERE id = ?', [$id]);
        return $page ? (new SiteController())->renderPage($page, true) : (new DashboardController())->notFound();
    }

    /** Anteprima live del builder: rende le sezioni inviate senza salvarle (Builder::render le ripulisce). */
    public function builderPreview(int $id): Response
    {
        if (!DB::value('SELECT id FROM gf_pages WHERE id = ?', [$id]) || !\GF\Core\Edition::configurable()) {
            return Response::html('', 404);
        }
        $sections = json_decode(is_string($_POST['builder'] ?? null) ? $_POST['builder'] : '[]', true);
        return Response::html(Builder::render(is_array($sections) ? $sections : []));
    }
}
