<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Core\Audit;
use GF\Core\Auth;
use GF\Core\Cache;
use GF\Core\Response;
use GF\Modules\Categories;
use GF\Modules\Menu;
use GF\Repositories\Settings;

/** Modulo menu: modifica del menu principale (amministratori ed editor). */
final class MenuController extends Base
{
    public function index(): Response
    {
        if (Auth::isAuthor()) {
            return $this->forbidden();
        }
        $errors = [];
        $rows = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (isset($_POST['reset'])) {
                Settings::set('menu', '');
                Cache::contentChanged();
                Audit::log('menu.reset');
                return $this->back('/admin/menu', 'Menu ripristinato: ora mostra le pagine con «Nel menu».');
            }
            if (isset($_POST['add_category']) && module('homesections')) {
                return $this->addCategory((int) $this->in('add_category'), $this->in('position'));
            }
            [$items, $errors] = Menu::fromInput($_POST['m'] ?? []);
            if (!$errors && !$items) {
                $errors[] = 'Il menu deve avere almeno una voce (oppure usa «Ripristina dalle pagine»).';
            }
            if (!$errors) {
                Settings::set('menu', json_encode($items, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
                Cache::contentChanged();
                Audit::log('menu.update', count($items) . ' voci');
                return $this->back('/admin/menu', 'Menu salvato.');
            }
            $rows = array_values(array_filter((array) ($_POST['m'] ?? []), 'is_array'));
        }
        if ($rows === null) {
            $rows = [];
            foreach (Menu::saved() as $it) {
                $rows[] = ['label' => $it['label'], 'url' => $it['url'], 'sub' => false, 'auto' => !empty($it['auto'])];
                foreach ($it['children'] ?? [] as $c) {
                    $rows[] = ['label' => $c['label'], 'url' => $c['url'], 'sub' => true];
                }
            }
        }
        return $this->view('menu', [
            'rows' => $rows,
            'custom' => Settings::json('menu') !== [],
            'suggestions' => Menu::suggestions(),
            'categories' => module('homesections') ? Categories::all() : [],
            'mainItems' => array_column(Menu::saved(), 'label'),
            'errors' => $errors,
        ], 'Menu');
    }

    /** Aggiunge una categoria al menu: come voce principale (con le sue sottocategorie in tendina) o come sottovoce. */
    private function addCategory(int $id, string $position): Response
    {
        $c = Categories::find($id);
        if (!$c) {
            return $this->back('/admin/menu', 'Scegli una categoria.', 'error');
        }
        $items = Menu::saved();
        $entry = ['label' => $c['name'], 'url' => '/category/' . $c['slug'] . '/'];
        if ($position === 'main') {
            $children = [];
            foreach (Categories::all() as $sub) {
                if ((int) $sub['parent_id'] === $id) {
                    $children[] = ['label' => $sub['name'], 'url' => '/category/' . $sub['slug'] . '/'];
                }
            }
            $items[] = $entry + ['children' => $children];
        } elseif (ctype_digit($position) && isset($items[(int) $position])) {
            $items[(int) $position]['children'][] = $entry;
        } else {
            return $this->back('/admin/menu', 'Scegli dove inserirla.', 'error');
        }
        Settings::set('menu', json_encode(array_values($items), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        Cache::contentChanged();
        Audit::log('menu.update', 'categoria ' . $c['name']);
        return $this->back('/admin/menu', '«' . $c['name'] . '» aggiunta al menu.');
    }
}
