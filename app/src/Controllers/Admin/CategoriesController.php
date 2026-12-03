<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Core\Audit;
use GF\Core\Auth;
use GF\Core\Cache;
use GF\Core\Response;
use GF\Modules\Categories;

/** Modulo homesections: categorie del blog con sottocategorie (amministratori ed editor). */
final class CategoriesController extends Base
{
    public function index(): Response
    {
        if (Auth::isAuthor()) {
            return $this->forbidden();
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            [$id, $errors] = Categories::save(null, $this->in('name'), $this->in('slug'), (int) $this->in('parent_id') ?: null);
            if ($errors) {
                return $this->back('/admin/categorie', implode(' ', $errors), 'error');
            }
            Cache::contentChanged();
            Audit::log('category.create', "#$id " . $this->in('name'));
            return $this->back('/admin/categorie', 'Categoria creata. Per mostrarla nel menu vai in Menu.');
        }
        return $this->view('categories', ['rows' => Categories::all()], 'Categorie');
    }

    public function edit(int $id): Response
    {
        if (Auth::isAuthor()) {
            return $this->forbidden();
        }
        $c = Categories::find($id);
        if (!$c) {
            return (new DashboardController())->notFound();
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if ($this->in('action') === 'delete') {
                Categories::delete($id);
                Cache::contentChanged();
                Audit::log('category.delete', "#$id {$c['name']}");
                return $this->back('/admin/categorie', 'Categoria eliminata. Gli articoli restano pubblicati.');
            }
            [, $errors] = Categories::save($id, $this->in('name'), $this->in('slug'), (int) $this->in('parent_id') ?: null);
            if ($errors) {
                return $this->back("/admin/categorie/$id", implode(' ', $errors), 'error');
            }
            Cache::contentChanged();
            Audit::log('category.update', "#$id " . $this->in('name'));
            return $this->back("/admin/categorie/$id", 'Salvato.');
        }
        $parents = array_filter(Categories::all(), fn ($r) => $r['depth'] === 0 && (int) $r['id'] !== $id);
        return $this->view('category-form', ['c' => $c, 'parents' => $parents], 'Modifica categoria');
    }
}
