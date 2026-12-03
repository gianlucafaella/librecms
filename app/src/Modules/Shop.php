<?php
declare(strict_types=1);

namespace GF\Modules;

use GF\Core\Database as DB;
use GF\Repositories\Settings;

/**
 * Modulo shop, catalogo: prodotti semplici, con varianti (combinazioni degli attributi) e digitali; categorie; filtri.
 * Prezzi in centesimi, una sola valuta (impostazione shop_currency, EUR). Stock: per prodotto (gestione facoltativa)
 * o per variante (vuoto = illimitato); «ordinabile se esaurito» (backorders) vale per tutto il prodotto.
 */
final class Shop
{
    public const VIEWS = ['grid' => 'Griglia', 'list' => 'Elenco', 'compact' => 'Compatta'];
    public const SORTS = ['' => 'In evidenza', 'new' => 'Novità', 'price' => 'Prezzo crescente', 'price-desc' => 'Prezzo decrescente', 'name' => 'Nome A–Z'];
    public const TAX_CLASSES = ['standard' => 'Aliquota ordinaria', 'reduced' => 'Aliquota ridotta', 'super' => 'Aliquota super ridotta', 'zero' => 'Esente / non imponibile'];
    public const MAX_VARIANTS = 100;
    public const FILE_EXT = ['zip', 'pdf', 'epub', 'mobi', 'mp3', 'm4a', 'flac', 'wav', 'ogg', 'mp4', 'jpg', 'jpeg', 'png', 'webp', 'txt'];
    private const SYMBOLS = ['EUR' => '€', 'USD' => '$', 'GBP' => '£', 'CHF' => 'CHF'];
    private const COLS = 'p.*, m.path AS image_path, m.alt AS image_alt';
    private const JOIN = 'gf_products p LEFT JOIN gf_media m ON m.id = p.image_media_id';

    // --- Prezzi e disponibilità ------------------------------------------------------------------

    public static function currency(): string
    {
        return (string) Settings::get('shop_currency') ?: 'EUR';
    }

    /** 1234 → «12,34 €». */
    public static function money(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.') . "\u{a0}" . (self::SYMBOLS[self::currency()] ?? self::currency());
    }

    /** «12,50», «12.50», «1.234,50» → centesimi; null se vuoto o non valido. */
    public static function cents(string $v): ?int
    {
        $v = str_replace([' ', "\u{a0}", '€'], '', trim($v));
        if (str_contains($v, ',')) {
            $v = str_replace(['.', ','], ['', '.'], $v);
        }
        return preg_match('/^\d{1,7}(\.\d{1,2})?$/', $v) ? (int) round((float) $v * 100) : null;
    }

    /** Centesimi → «12,50» per i campi dei moduli. */
    public static function decimal(?int $cents): string
    {
        return $cents === null ? '' : number_format($cents / 100, 2, ',', '');
    }

    /** Prezzo effettivo e prezzo pieno da barrare (null se non in saldo) di un prodotto o di una sua variante. */
    public static function itemPrice(array $p, ?array $v = null): array
    {
        $src = $v !== null && $v['price'] !== null ? $v : $p;
        $price = (int) $src['price'];
        $sale = $src['sale_price'];
        return $sale !== null && (int) $sale < $price ? [(int) $sale, $price] : [$price, null];
    }

    /** Quantità disponibile; null = non gestita (illimitata). */
    public static function stockOf(array $p, ?array $v = null): ?int
    {
        if ($v !== null) {
            return $v['stock'] === null ? null : (int) $v['stock'];
        }
        return $p['manage_stock'] ? (int) $p['stock'] : null;
    }

    public static function available(array $p, ?array $v = null): bool
    {
        $q = self::stockOf($p, $v);
        return $q === null || $q > 0 || (bool) $p['backorders'];
    }

    /** Disponibilità da mostrare: [classe, testo]. Per i prodotti con varianti senza variante scelta usa in_stock. */
    public static function stockLabel(array $p, ?array $v = null): array
    {
        if ($p['has_variants'] && $v === null) {
            return $p['in_stock'] ? ['in', 'Disponibile'] : ['out', 'Esaurito'];
        }
        $q = self::stockOf($p, $v);
        if ($q === null || $q > (int) $p['low_stock']) {
            return ['in', 'Disponibile'];
        }
        if ($q > 0) {
            return ['low', $q === 1 ? 'Ultimo pezzo' : "Ultimi $q pezzi"];
        }
        return $p['backorders'] ? ['backorder', 'Su ordinazione'] : ['out', 'Esaurito'];
    }

    /** Prezzo in elenco: «da 10,00 €» se le varianti hanno prezzi diversi, prezzo pieno barrato se in saldo. */
    public static function priceHtml(array $p): string
    {
        if ($p['has_variants']) {
            $min = (int) $p['price_min'];
            return '<span class="price">' . ($min !== (int) $p['price_max'] ? 'da ' : '') . e(self::money($min)) . '</span>';
        }
        [$price, $was] = self::itemPrice($p);
        return '<span class="price">' . ($was !== null ? '<del>' . e(self::money($was)) . '</del> <ins>' . e(self::money($price)) . '</ins>' : e(self::money($price))) . '</span>';
    }

    // --- Attributi e varianti --------------------------------------------------------------------

    /** «Taglia: S | M | L», una riga per attributo → [['name' => 'Taglia', 'values' => ['S', 'M', 'L']]] (al massimo 5 attributi da 30 valori). */
    public static function parseAttributes(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            if (!str_contains($line, ':')) {
                continue;
            }
            [$name, $vals] = explode(':', $line, 2);
            $name = mb_substr(trim(strip_tags($name)), 0, 100);
            $values = array_values(array_unique(array_filter(array_map(fn ($v) => mb_substr(trim(strip_tags($v)), 0, 100), explode('|', $vals)), 'strlen')));
            if ($name !== '' && $values && !isset($out[mb_strtolower($name)])) {
                $out[mb_strtolower($name)] = ['name' => $name, 'values' => array_slice($values, 0, 30)];
            }
        }
        return array_slice(array_values($out), 0, 5);
    }

    public static function attributesText(array $attrs): string
    {
        return implode("\n", array_map(fn ($a) => $a['name'] . ': ' . implode(' | ', $a['values']), $attrs));
    }

    /** Combinazioni degli attributi, al massimo MAX_VARIANTS: [['Taglia' => 'S', 'Colore' => 'Rosso'], …]. */
    public static function combinations(array $attrs): array
    {
        if (!$attrs) {
            return [];
        }
        $combos = [[]];
        foreach ($attrs as $a) {
            $next = [];
            foreach ($combos as $c) {
                foreach ($a['values'] as $v) {
                    $next[] = $c + [$a['name'] => $v];
                }
            }
            $combos = array_slice($next, 0, self::MAX_VARIANTS);
        }
        return $combos;
    }

    /** Chiave stabile di una combinazione (indipendente dall'ordine degli attributi). */
    public static function combo(array $c): string
    {
        ksort($c);
        return sha1(json_encode($c, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Varianti = combinazioni degli attributi: quelle esistenti conservano id e dati, le nuove si creano,
     * quelle di combinazioni non più valide si eliminano. $posted: [combo => [sku, price, sale, stock, enabled]].
     * @return list<string> errori (SKU già usati)
     */
    public static function syncVariants(int $productId, array $attrs, array $posted): array
    {
        $errors = [];
        $keep = [];
        foreach (self::combinations($attrs) as $i => $c) {
            $hash = self::combo($c);
            $keep[] = $hash;
            $label = mb_substr(implode(' / ', $c), 0, 255);
            $id = DB::value('SELECT id FROM gf_product_variants WHERE product_id = ? AND combo = ?', [$productId, $hash]);
            $p = $posted[$hash] ?? null;
            if (!is_array($p)) {
                $id ? DB::run('UPDATE gf_product_variants SET label = ?, sort = ? WHERE id = ?', [$label, $i, $id])
                    : DB::insert('gf_product_variants', ['product_id' => $productId, 'combo' => $hash, 'attrs' => json_encode($c, JSON_UNESCAPED_UNICODE), 'label' => $label, 'sort' => $i]);
                continue;
            }
            $sku = mb_substr(trim((string) ($p['sku'] ?? '')), 0, 64) ?: null;
            if ($sku !== null && (DB::value('SELECT id FROM gf_products WHERE sku = ?', [$sku])
                || DB::value('SELECT id FROM gf_product_variants WHERE sku = ? AND NOT (product_id = ? AND combo = ?)', [$sku, $productId, $hash]))) {
                $errors[] = "SKU «{$sku}» già usato.";
                $sku = null;
            }
            $price = self::cents((string) ($p['price'] ?? ''));
            $sale = self::cents((string) ($p['sale'] ?? ''));
            $stock = trim((string) ($p['stock'] ?? ''));
            $row = ['attrs' => json_encode($c, JSON_UNESCAPED_UNICODE), 'label' => $label, 'sku' => $sku, 'price' => $price,
                'sale_price' => $price !== null && $sale !== null && $sale < $price ? $sale : null,
                'stock' => preg_match('/^-?\d{1,7}$/', $stock) ? (int) $stock : null, 'enabled' => (int) !empty($p['enabled']), 'sort' => $i];
            if ($id) {
                DB::run('UPDATE gf_product_variants SET attrs = ?, label = ?, sku = ?, price = ?, sale_price = ?, stock = ?, enabled = ?, sort = ? WHERE id = ?', [...array_values($row), $id]);
            } else {
                DB::insert('gf_product_variants', ['product_id' => $productId, 'combo' => $hash] + $row);
            }
        }
        DB::run('DELETE FROM gf_product_variants WHERE product_id = ?' . ($keep ? ' AND combo NOT IN (' . implode(',', array_fill(0, count($keep), '?')) . ')' : ''), [$productId, ...$keep]);
        return $errors;
    }

    /** Ricalcola prezzo minimo/massimo, saldo, disponibilità e indice degli attributi (filtri). */
    public static function refresh(int $id): void
    {
        $p = DB::one('SELECT * FROM gf_products WHERE id = ?', [$id]);
        if (!$p) {
            return;
        }
        $items = $p['has_variants'] ? self::variants($id) : [null];
        $prices = [];
        $sale = $stock = false;
        foreach ($items as $v) {
            [$price, $was] = self::itemPrice($p, $v);
            $prices[] = $price;
            $sale = $sale || $was !== null;
            $stock = $stock || self::available($p, $v);
        }
        DB::run('UPDATE gf_products SET price_min = ?, price_max = ?, on_sale = ?, in_stock = ? WHERE id = ?',
            [$prices ? min($prices) : 0, $prices ? max($prices) : 0, (int) $sale, (int) $stock, $id]);
        DB::run('DELETE FROM gf_product_attrs WHERE product_id = ?', [$id]);
        foreach (json_data($p['attributes']) as $a) {
            foreach ($a['values'] ?? [] as $v) {
                DB::run('INSERT IGNORE INTO gf_product_attrs (product_id, name, value) VALUES (?, ?, ?)', [$id, $a['name'], $v]);
            }
        }
    }

    // --- Lettura del catalogo --------------------------------------------------------------------

    public static function product(string $slug): ?array
    {
        return DB::one('SELECT ' . self::COLS . ' FROM ' . self::JOIN . " WHERE p.slug = ? AND p.status = 'published'", [$slug]);
    }

    public static function variants(int $productId, bool $enabledOnly = true): array
    {
        return DB::all('SELECT * FROM gf_product_variants WHERE product_id = ?' . ($enabledOnly ? ' AND enabled = 1' : '') . ' ORDER BY sort, id', [$productId]);
    }

    /** Immagine principale più quelle della galleria, nell'ordine scelto. */
    public static function images(array $p): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', [(int) $p['image_media_id'], ...json_data($p['gallery'])]))));
        if (!$ids) {
            return [];
        }
        $rows = array_column(DB::all("SELECT id, path, alt FROM gf_media WHERE mime LIKE 'image/%' AND id IN (" . implode(',', $ids) . ')'), null, 'id');
        return array_values(array_filter(array_map(fn ($id) => $rows[$id] ?? null, $ids)));
    }

    public static function categories(): array
    {
        return DB::all("SELECT c.*, (SELECT COUNT(*) FROM gf_product_category_map x JOIN gf_products p ON p.id = x.product_id AND p.status = 'published'
            WHERE x.category_id = c.id) AS products FROM gf_product_categories c ORDER BY c.sort, c.name");
    }

    public static function category(string $slug): ?array
    {
        return DB::one('SELECT * FROM gf_product_categories WHERE slug = ?', [$slug]);
    }

    public static function productCategories(int $productId): array
    {
        return DB::all('SELECT c.* FROM gf_product_categories c JOIN gf_product_category_map x ON x.category_id = c.id WHERE x.product_id = ? ORDER BY c.sort, c.name', [$productId]);
    }

    /** Una categoria e tutte le sue discendenti. */
    public static function categoryIds(int $id): array
    {
        $children = [];
        foreach (DB::all('SELECT id, parent_id FROM gf_product_categories WHERE parent_id IS NOT NULL') as $c) {
            $children[(int) $c['parent_id']][] = (int) $c['id'];
        }
        $ids = [$id];
        for ($i = 0; $i < count($ids) && $i < 500; $i++) {
            array_push($ids, ...array_diff($children[$ids[$i]] ?? [], $ids));
        }
        return $ids;
    }

    /**
     * Prodotti pubblicati filtrati e ordinati.
     * $f: cat (id), min/max (centesimi), attrs [nome => [valori]], stock (bool), q, sort, page, per.
     * @return array{rows: list<array>, total: int}
     */
    public static function catalog(array $f): array
    {
        $where = ["p.status = 'published'"];
        $args = [];
        if (!empty($f['stock']) || Settings::get('shop_hide_out')) {
            $where[] = 'p.in_stock = 1';
        }
        if (!empty($f['cat'])) {
            $ids = self::categoryIds((int) $f['cat']);
            $where[] = 'EXISTS (SELECT 1 FROM gf_product_category_map x WHERE x.product_id = p.id AND x.category_id IN (' . implode(',', $ids) . '))';
        }
        if (isset($f['min'])) {
            $where[] = 'p.price_max >= ?';
            $args[] = (int) $f['min'];
        }
        if (isset($f['max'])) {
            $where[] = 'p.price_min <= ?';
            $args[] = (int) $f['max'];
        }
        foreach ($f['attrs'] ?? [] as $name => $values) {
            $where[] = 'EXISTS (SELECT 1 FROM gf_product_attrs a WHERE a.product_id = p.id AND a.name = ? AND a.value IN (' . implode(',', array_fill(0, count($values), '?')) . '))';
            array_push($args, (string) $name, ...array_map('strval', $values));
        }
        if (($f['q'] ?? '') !== '') {
            $where[] = '(p.name LIKE ? OR p.sku = ?)';
            array_push($args, '%' . addcslashes((string) $f['q'], '%_\\') . '%', (string) $f['q']);
        }
        $order = match ($f['sort'] ?? '') {
            'new' => 'p.created_at DESC, p.id DESC',
            'price' => 'p.price_min, p.name',
            'price-desc' => 'p.price_max DESC, p.name',
            'name' => 'p.name',
            default => 'p.featured DESC, p.sort, p.created_at DESC, p.id DESC',
        };
        $sql = ' FROM ' . self::JOIN . ' WHERE ' . implode(' AND ', $where);
        $per = max(1, min(60, (int) ($f['per'] ?? 12)));
        $page = max(1, (int) ($f['page'] ?? 1));
        return [
            'rows' => DB::all('SELECT ' . self::COLS . $sql . " ORDER BY $order LIMIT $per OFFSET " . (($page - 1) * $per), $args),
            'total' => (int) DB::value('SELECT COUNT(*)' . $sql, $args),
        ];
    }

    /** Attributi dei prodotti pubblicati per i filtri, nell'ordine in cui sono stati scritti: [nome => [valori]]. */
    public static function facets(): array
    {
        $out = [];
        foreach (DB::all("SELECT attributes FROM gf_products WHERE status = 'published' AND attributes IS NOT NULL ORDER BY sort, id") as $r) {
            foreach (json_data($r['attributes']) as $a) {
                $out[$a['name']] = array_values(array_unique([...$out[$a['name']] ?? [], ...$a['values']]));
            }
        }
        return $out;
    }

    /** Prezzo più basso e più alto del catalogo pubblicato (centesimi). */
    public static function priceRange(): array
    {
        $r = DB::one("SELECT MIN(price_min) AS lo, MAX(price_max) AS hi FROM gf_products WHERE status = 'published'");
        return [(int) ($r['lo'] ?? 0), (int) ($r['hi'] ?? 0)];
    }

    /** Prodotti correlati: stesse categorie, poi gli ultimi pubblicati. */
    public static function related(array $p, int $n = 4): array
    {
        return DB::all('SELECT ' . self::COLS . ' FROM ' . self::JOIN . " WHERE p.status = 'published' AND p.id <> ?
            ORDER BY EXISTS (SELECT 1 FROM gf_product_category_map a JOIN gf_product_category_map b ON b.category_id = a.category_id AND b.product_id = ? WHERE a.product_id = p.id) DESC,
            p.featured DESC, p.created_at DESC LIMIT $n", [(int) $p['id'], (int) $p['id']]);
    }

    public static function url(array $p): string
    {
        return '/prodotto/' . $p['slug'] . '/';
    }

    /** Scheda prodotto per griglia/elenco del negozio e per il widget del builder. */
    public static function card(array $p): string
    {
        $url = e(self::url($p));
        [$cls, $label] = self::stockLabel($p);
        return '<article class="p-card"><a class="p-card-img" href="' . $url . '" tabindex="-1" aria-hidden="true">'
            . (!empty($p['image_path']) ? '<img src="/media/' . e($p['image_path']) . '" alt="" loading="lazy">' : '<span class="p-noimg"></span>')
            . ($p['on_sale'] ? '<span class="p-badge">Offerta</span>' : '') . '</a>'
            . '<div class="p-card-body"><h3><a href="' . $url . '">' . e($p['name']) . '</a></h3>'
            . (!empty($p['excerpt']) ? '<p class="p-excerpt">' . e(excerpt((string) $p['excerpt'], 140)) . '</p>' : '')
            . '<p class="p-meta">' . self::priceHtml($p) . ' <span class="stock stock-' . $cls . '">' . e($label) . '</span></p></div></article>';
    }

    // --- Builder ---------------------------------------------------------------------------------

    /** Widget «Prodotti» del builder visuale. */
    public static function registerBuilder(): void
    {
        $cats = array_column(DB::all('SELECT slug, name FROM gf_product_categories ORDER BY sort, name'), 'name', 'slug');
        \GF\Builder\Builder::register('products', ['Prodotti', [
            'source' => ['select', 'Quali', ['featured' => 'In evidenza', 'new' => 'Novità', 'sale' => 'In offerta', 'category' => 'Da una categoria']],
            'category' => ['select', 'Categoria', ['' => '—'] + $cats],
            'count' => ['number', 'Quanti', [1, 12]],
            'layout' => ['select', 'Vista', ['grid' => 'Griglia', 'list' => 'Elenco']],
        ]], function (array $w): string {
            $f = ['per' => (int) $w['count'], 'sort' => $w['source'] === 'new' ? 'new' : ''];
            if ($w['source'] === 'category') {
                $c = self::category((string) $w['category']);
                if (!$c) {
                    return '';
                }
                $f['cat'] = (int) $c['id'];
            }
            $rows = self::catalog($f)['rows'];
            if ($w['source'] === 'sale') {
                $rows = array_slice(array_values(array_filter(self::catalog(['per' => 60])['rows'], fn ($p) => $p['on_sale'])), 0, (int) $w['count']);
            }
            return $rows ? '<div class="p-' . ($w['layout'] === 'list' ? 'list' : 'grid') . '">' . implode('', array_map([self::class, 'card'], $rows)) . '</div>' : '';
        });
    }
}
