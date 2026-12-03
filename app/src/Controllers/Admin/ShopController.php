<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Core\Audit;
use GF\Core\Auth;
use GF\Core\Cache;
use GF\Core\Database as DB;
use GF\Core\HtmlCleaner;
use GF\Core\Response;
use GF\Modules\Shop;
use GF\Repositories\Settings;

/** Modulo shop nel pannello: prodotti e categorie (amministratori ed editor), impostazioni del negozio (amministratori). */
final class ShopController extends Base
{
    public function index(): Response
    {
        if (Auth::isAuthor()) {
            return $this->forbidden();
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $name = mb_substr(strip_tags($this->in('name')), 0, 190);
            if ($name === '') {
                return $this->back('/admin/prodotti', 'Il nome è obbligatorio.', 'error');
            }
            $now = date('Y-m-d H:i:s');
            $id = DB::insert('gf_products', ['slug' => $this->uniqueSlug('gf_products', $name), 'name' => $name, 'status' => 'draft',
                'sort' => (int) DB::value('SELECT COALESCE(MAX(sort), 0) + 1 FROM gf_products'), 'created_at' => $now, 'updated_at' => $now]);
            Audit::log('product.create', "#$id $name");
            return $this->back("/admin/prodotti/$id", 'Prodotto creato in bozza.');
        }
        $q = trim((string) ($_GET['q'] ?? ''));
        $rows = DB::all('SELECT p.*, (SELECT COUNT(*) FROM gf_product_variants v WHERE v.product_id = p.id AND v.enabled = 1) AS variants FROM gf_products p'
            . ($q !== '' ? ' WHERE p.name LIKE ? OR p.sku = ?' : '') . ' ORDER BY p.sort, p.name LIMIT 500', $q !== '' ? ['%' . addcslashes($q, '%_\\') . '%', $q] : []);
        return $this->view('products', ['rows' => $rows, 'q' => $q], 'Prodotti');
    }

    public function edit(int $id): Response
    {
        if (Auth::isAuthor()) {
            return $this->forbidden();
        }
        $p = DB::one('SELECT * FROM gf_products WHERE id = ?', [$id]);
        if (!$p) {
            return (new DashboardController())->notFound();
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            return $this->in('action') === 'delete' ? $this->delete($p) : $this->save($p);
        }
        return $this->view('product-form', [
            'p' => $p,
            'attrsText' => Shop::attributesText(json_data($p['attributes'])),
            'variants' => $p['has_variants'] ? Shop::variants($id, false) : [],
            'categories' => DB::all('SELECT id, name, parent_id FROM gf_product_categories ORDER BY sort, name'),
            'linked' => array_map('intval', array_column(DB::all('SELECT category_id FROM gf_product_category_map WHERE product_id = ?', [$id]), 'category_id')),
            'images' => DB::all("SELECT id, path, title FROM gf_media WHERE mime LIKE 'image/%' ORDER BY id DESC LIMIT 300"),
            'gallery' => array_map('intval', json_data($p['gallery'])),
        ], 'Prodotto: ' . $p['name']);
    }

    private function save(array $p): Response
    {
        $id = (int) $p['id'];
        $to = "/admin/prodotti/$id";
        $name = mb_substr(strip_tags($this->in('name')), 0, 190);
        $slug = Base::slugify($this->in('slug') ?: $name);
        $price = Shop::cents($this->in('price'));
        $sale = $this->in('sale_price') === '' ? null : Shop::cents($this->in('sale_price'));
        $sku = mb_substr($this->in('sku'), 0, 64) ?: null;
        $image = (int) $this->in('image_media_id');
        $errors = [];
        if ($name === '' || $slug === '') {
            $errors[] = 'Nome e slug sono obbligatori.';
        } elseif (DB::value('SELECT id FROM gf_products WHERE slug = ? AND id <> ?', [$slug, $id])) {
            $errors[] = 'Slug già usato da un altro prodotto.';
        }
        if ($price === null) {
            $errors[] = 'Prezzo non valido (es. 19,90).';
        }
        if ($this->in('sale_price') !== '' && ($sale === null || $sale >= (int) $price)) {
            $errors[] = 'Il prezzo scontato deve essere minore del prezzo.';
        }
        if ($sku !== null && (DB::value('SELECT id FROM gf_products WHERE sku = ? AND id <> ?', [$sku, $id]) || DB::value('SELECT id FROM gf_product_variants WHERE sku = ?', [$sku]))) {
            $errors[] = 'SKU già usato.';
        }
        if ($image && !DB::value("SELECT id FROM gf_media WHERE id = ? AND mime LIKE 'image/%'", [$image])) {
            $errors[] = 'Immagine inesistente.';
        }
        $file = $errors ? [$p['file_path'], $p['file_name']] : $this->upload($p, $errors);
        if ($errors) {
            return $this->back($to, implode(' ', $errors), 'error');
        }
        $attrs = Shop::parseAttributes($this->in('attributes'));
        $hasVariants = isset($_POST['has_variants']) && $attrs ? 1 : 0;
        $gallery = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['gallery'] ?? [])))));
        $gallery = $gallery ? array_map('intval', array_column(DB::all("SELECT id FROM gf_media WHERE mime LIKE 'image/%' AND id IN (" . implode(',', $gallery) . ')'), 'id')) : [];
        $tax = $this->in('tax_class');
        DB::run('UPDATE gf_products SET name = ?, slug = ?, status = ?, excerpt = ?, body = ?, price = ?, sale_price = ?, sku = ?, manage_stock = ?, stock = ?, low_stock = ?,
            backorders = ?, tax_class = ?, weight = ?, image_media_id = ?, gallery = ?, attributes = ?, has_variants = ?, digital = ?, file_path = ?, file_name = ?,
            download_limit = ?, download_days = ?, featured = ?, sort = ?, updated_at = NOW() WHERE id = ?', [
            $name, $slug, $this->in('status') === 'published' ? 'published' : 'draft', mb_substr(strip_tags($this->in('excerpt')), 0, 1000) ?: null,
            HtmlCleaner::clean($this->in('body')) ?: null, $price, $sale, $sku, isset($_POST['manage_stock']) ? 1 : 0, (int) $this->in('stock'),
            max(0, (int) $this->in('low_stock', '2')), isset($_POST['backorders']) ? 1 : 0, isset(Shop::TAX_CLASSES[$tax]) ? $tax : 'standard',
            max(0, min(1000000, (int) $this->in('weight'))), $image ?: null, $gallery ? json_encode($gallery) : null,
            $attrs ? json_encode($attrs, JSON_UNESCAPED_UNICODE) : null, $hasVariants, isset($_POST['digital']) ? 1 : 0, $file[0], $file[1],
            max(0, min(1000, (int) $this->in('download_limit', '5'))), max(0, min(3650, (int) $this->in('download_days', '30'))),
            isset($_POST['featured']) ? 1 : 0, (int) $this->in('sort'), $id]);
        $cats = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['categories'] ?? [])))));
        DB::run('DELETE FROM gf_product_category_map WHERE product_id = ?', [$id]);
        if ($cats) {
            DB::run('INSERT IGNORE INTO gf_product_category_map (product_id, category_id) SELECT ?, id FROM gf_product_categories WHERE id IN (' . implode(',', $cats) . ')', [$id]);
        }
        $warnings = $hasVariants ? Shop::syncVariants($id, $attrs, is_array($_POST['variants'] ?? null) ? $_POST['variants'] : []) : [];
        if (!$hasVariants) {
            DB::run('DELETE FROM gf_product_variants WHERE product_id = ?', [$id]);
        }
        Shop::refresh($id);
        if ($slug !== $p['slug'] && $p['status'] === 'published') {
            DB::run('INSERT INTO gf_redirects (source, target, code, created_at) VALUES (?, ?, 301, NOW()) ON DUPLICATE KEY UPDATE target = VALUES(target), code = 301',
                ['/prodotto/' . $p['slug'] . '/', '/prodotto/' . $slug . '/']);
        }
        Cache::contentChanged();
        Audit::log('product.update', "#$id $name");
        return $this->back($to, $warnings ? 'Salvato, ma: ' . implode(' ', $warnings) : 'Salvato.', $warnings ? 'error' : 'ok');
    }

    /** File del prodotto digitale: fuori dalla cartella pubblica, nome casuale. @return array{0: ?string, 1: ?string} file salvato, nome originale */
    private function upload(array $p, array &$errors): array
    {
        $keep = [$p['file_path'], $p['file_name']];
        if (isset($_POST['remove_file'])) {
            self::removeFile($p['file_path']);
            $keep = [null, null];
        }
        $f = $_FILES['file'] ?? null;
        if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return $keep;
        }
        $ext = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
            $errors[] = 'Caricamento del file non riuscito (dimensione massima del server?).';
            return $keep;
        }
        if (!in_array($ext, Shop::FILE_EXT, true)) {
            $errors[] = 'Tipo di file non ammesso (' . implode(', ', Shop::FILE_EXT) . ').';
            return $keep;
        }
        $dir = STORAGE_PATH . '/shop-files';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $name = bin2hex(random_bytes(16)) . '.' . $ext;
        if (!move_uploaded_file((string) $f['tmp_name'], "$dir/$name")) {
            $errors[] = 'Impossibile salvare il file.';
            return $keep;
        }
        self::removeFile($keep[0]);
        return [$name, mb_substr(basename(str_replace('\\', '/', (string) $f['name'])), 0, 255)];
    }

    private static function removeFile(?string $name): void
    {
        if ($name && preg_match('/^[a-f0-9]{32}\.[a-z0-9]+$/', $name) && is_file(STORAGE_PATH . '/shop-files/' . $name)) {
            @unlink(STORAGE_PATH . '/shop-files/' . $name);
        }
    }

    private function delete(array $p): Response
    {
        DB::run('DELETE FROM gf_products WHERE id = ?', [$p['id']]);
        self::removeFile($p['file_path']);
        Cache::contentChanged();
        Audit::log('product.delete', "#{$p['id']} {$p['name']}");
        return $this->back('/admin/prodotti', 'Prodotto eliminato.');
    }

    // --- Categorie --------------------------------------------------------------------------------

    public function categories(): Response
    {
        if (Auth::isAuthor()) {
            return $this->forbidden();
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $name = mb_substr(strip_tags($this->in('name')), 0, 190);
            if ($name === '') {
                return $this->back('/admin/prodotti/categorie', 'Il nome è obbligatorio.', 'error');
            }
            $parent = (int) $this->in('parent_id');
            $id = DB::insert('gf_product_categories', ['slug' => $this->uniqueSlug('gf_product_categories', $name), 'name' => $name,
                'parent_id' => $parent && DB::value('SELECT id FROM gf_product_categories WHERE id = ?', [$parent]) ? $parent : null]);
            Cache::contentChanged();
            Audit::log('product_category.create', "#$id $name");
            return $this->back('/admin/prodotti/categorie', 'Categoria creata.');
        }
        return $this->view('product-categories', ['rows' => Shop::categories()], 'Categorie prodotto');
    }

    public function category(int $id): Response
    {
        if (Auth::isAuthor()) {
            return $this->forbidden();
        }
        $c = DB::one('SELECT * FROM gf_product_categories WHERE id = ?', [$id]);
        if (!$c) {
            return (new DashboardController())->notFound();
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if ($this->in('action') === 'delete') {
                DB::run('DELETE FROM gf_product_categories WHERE id = ?', [$id]);
                Cache::contentChanged();
                Audit::log('product_category.delete', "#$id {$c['name']}");
                return $this->back('/admin/prodotti/categorie', 'Categoria eliminata (i prodotti restano).');
            }
            $name = mb_substr(strip_tags($this->in('name')), 0, 190);
            $slug = Base::slugify($this->in('slug') ?: $name);
            $parent = (int) $this->in('parent_id');
            if ($name === '' || $slug === '' || DB::value('SELECT id FROM gf_product_categories WHERE slug = ? AND id <> ?', [$slug, $id])) {
                return $this->back("/admin/prodotti/categorie/$id", 'Nome obbligatorio e slug non già usato.', 'error');
            }
            if ($parent && in_array($parent, Shop::categoryIds($id), true)) {
                return $this->back("/admin/prodotti/categorie/$id", 'Una categoria non può stare dentro sé stessa o una sua sottocategoria.', 'error');
            }
            DB::run('UPDATE gf_product_categories SET name = ?, slug = ?, parent_id = ?, description = ?, sort = ? WHERE id = ?', [
                $name, $slug, $parent && DB::value('SELECT id FROM gf_product_categories WHERE id = ?', [$parent]) ? $parent : null,
                HtmlCleaner::clean($this->in('description')) ?: null, (int) $this->in('sort'), $id]);
            Cache::contentChanged();
            Audit::log('product_category.update', "#$id $name");
            return $this->back("/admin/prodotti/categorie/$id", 'Salvato.');
        }
        return $this->view('product-category-form', ['c' => $c, 'all' => DB::all('SELECT id, name FROM gf_product_categories WHERE id <> ? ORDER BY sort, name', [$id])], 'Categoria: ' . $c['name']);
    }

    // --- Impostazioni -----------------------------------------------------------------------------

    public function settings(): Response
    {
        if ((Auth::user()['role'] ?? '') !== 'admin') {
            return $this->forbidden();
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $view = $this->in('shop_view');
            $cur = strtoupper($this->in('shop_currency'));
            Settings::set('shop_view', isset(Shop::VIEWS[$view]) ? $view : 'grid');
            Settings::set('shop_per_page', (string) max(4, min(60, (int) $this->in('shop_per_page', '12'))));
            Settings::set('shop_currency', preg_match('/^[A-Z]{3}$/', $cur) ? $cur : 'EUR');
            Settings::set('shop_hide_out', isset($_POST['shop_hide_out']) ? '1' : '');
            Settings::set('shop_prices_include_tax', isset($_POST['shop_prices_include_tax']) ? '1' : '0');
            $notify = $this->in('shop_notify_email');
            Settings::set('shop_notify_email', filter_var($notify, FILTER_VALIDATE_EMAIL) ? mb_strtolower($notify) : '');
            Settings::set('shop_country', isset(\GF\Modules\Cart::COUNTRIES[$this->in('shop_country')]) ? $this->in('shop_country') : 'IT');
            $taxes = [];
            foreach (is_array($_POST['tax'] ?? null) ? $_POST['tax'] : [] as $r) {
                $country = strtoupper(trim((string) ($r['country'] ?? '')));
                $class = (string) ($r['class'] ?? '');
                $rate = trim(str_replace(',', '.', (string) ($r['rate'] ?? '')));
                if (($country === '*' || isset(\GF\Modules\Cart::COUNTRIES[$country])) && isset(Shop::TAX_CLASSES[$class]) && preg_match('/^\d{1,2}(\.\d{1,2})?$|^100$/', $rate)) {
                    $taxes["$country|$class"] = [$country, $class, (int) round((float) $rate * 100)];
                }
            }
            if (is_array($_POST['tax'] ?? null)) { // la tabella delle aliquote si sostituisce solo se inviata
                DB::run('DELETE FROM gf_tax_rates');
                foreach ($taxes as $t) {
                    DB::run('INSERT INTO gf_tax_rates (country, class, rate) VALUES (?, ?, ?)', $t);
                }
            }
            Cache::contentChanged();
            Audit::log('shop.settings', 'catalogo e IVA');
            return $this->back('/admin/negozio', 'Impostazioni salvate.');
        }
        return $this->view('shop-settings', ['s' => Settings::all(), 'taxes' => DB::all('SELECT country, class, rate FROM gf_tax_rates ORDER BY country, class')], 'Negozio');
    }

    private function uniqueSlug(string $table, string $name): string
    {
        $base = Base::slugify($name) ?: 'prodotto';
        $slug = $base;
        for ($i = 2; DB::value("SELECT id FROM $table WHERE slug = ?", [$slug]); $i++) {
            $slug = "$base-$i";
        }
        return $slug;
    }
}
