<?php
/**
 * Modulo shop: catalogo con viste (griglia, elenco, compatta) e filtri. Funziona senza JS (moduli GET).
 * @var array $products @var int $total @var int $page @var int $pages @var string $display (griglia, elenco, compatta; non $view, usato da View::partial) @var string $sort @var array $query
 * @var string $base @var array $facets @var array $sel @var array $categories @var ?array $cat @var string $title @var array $range
 */
use GF\Core\View;
use GF\Modules\Shop;

$link = function (array $over) use ($base, $query): string {
    $q = array_filter($over + $query, fn ($v) => $v !== '' && $v !== null && $v !== []);
    return $base . ($q ? '?' . http_build_query($q) : '');
};
$hidden = function (array $keep) use ($query): string {
    $h = '';
    foreach (explode('&', http_build_query(array_intersect_key($query, array_flip($keep)))) as $pair) {
        if ($pair !== '') {
            [$k, $v] = array_map('urldecode', explode('=', $pair, 2) + [1 => '']);
            $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
        }
    }
    return $h;
};
$roots = array_filter($categories, fn ($c) => $c['parent_id'] === null);
$children = [];
foreach ($categories as $c) {
    if ($c['parent_id'] !== null) {
        $children[(int) $c['parent_id']][] = $c;
    }
}
$current = fn ($c) => $cat && (int) $cat['id'] === (int) $c['id'] ? ' aria-current="page"' : '';
$reset = array_intersect_key($query, ['ordina' => 1, 'vista' => 1]);
?>
<?= View::partial('partials/page-hero', ['title' => $title, 'kicker' => $cat ? 'Negozio' : 'Catalogo', 'intro' => $cat['description'] ?? null]) ?>
<div class="wrap section-tight shop">
  <aside class="shop-filters" aria-label="Filtri">
    <form method="get" action="<?= e($base) ?>">
      <?= $hidden(['ordina', 'vista']) ?>
      <label class="shop-field">Cerca <input type="search" name="cerca" value="<?= e($query['cerca'] ?? '') ?>" placeholder="Nome o codice"></label>
      <?php if ($categories): ?>
      <nav class="shop-cats" aria-label="Categorie">
        <p class="shop-legend">Categorie</p>
        <ul>
          <li><a href="/negozio/"<?= !$cat ? ' aria-current="page"' : '' ?>>Tutti i prodotti</a></li>
          <?php foreach ($roots as $c): ?>
          <li><a href="/negozio/categoria/<?= e($c['slug']) ?>/"<?= $current($c) ?>><?= e($c['name']) ?></a>
            <?php if (!empty($children[(int) $c['id']])): ?><ul>
              <?php foreach ($children[(int) $c['id']] as $s): ?><li><a href="/negozio/categoria/<?= e($s['slug']) ?>/"<?= $current($s) ?>><?= e($s['name']) ?></a></li><?php endforeach ?>
            </ul><?php endif ?></li>
          <?php endforeach ?>
        </ul>
      </nav>
      <?php endif ?>
      <fieldset class="shop-price">
        <legend class="shop-legend">Prezzo (<?= e(Shop::currency()) ?>)</legend>
        <label>Da <input name="min" inputmode="decimal" value="<?= e($query['min'] ?? '') ?>" placeholder="<?= e((string) intdiv($range[0], 100)) ?>"></label>
        <label>a <input name="max" inputmode="decimal" value="<?= e($query['max'] ?? '') ?>" placeholder="<?= e((string) (int) ceil($range[1] / 100)) ?>"></label>
      </fieldset>
      <?php foreach ($facets as $name => $values): ?>
      <fieldset class="shop-attr">
        <legend class="shop-legend"><?= e($name) ?></legend>
        <?php foreach ($values as $v): ?>
        <label class="shop-check"><input type="checkbox" name="f[<?= e($name) ?>][]" value="<?= e($v) ?>"<?= in_array($v, $sel[$name] ?? [], true) ? ' checked' : '' ?>> <?= e($v) ?></label>
        <?php endforeach ?>
      </fieldset>
      <?php endforeach ?>
      <label class="shop-check"><input type="checkbox" name="disponibili" value="1"<?= isset($query['disponibili']) ? ' checked' : '' ?>> Solo disponibili</label>
      <p class="shop-actions"><button class="btn btn-primary">Filtra</button>
        <?php if (array_diff_key($query, $reset)): ?><a href="<?= e($base . ($reset ? '?' . http_build_query($reset) : '')) ?>">Azzera i filtri</a><?php endif ?></p>
    </form>
  </aside>

  <div class="shop-main">
    <div class="shop-bar">
      <p class="shop-count mono" role="status"><?= $total === 1 ? '1 prodotto' : $total . ' prodotti' ?></p>
      <form method="get" action="<?= e($base) ?>" class="shop-sort">
        <?= $hidden(['cerca', 'min', 'max', 'f', 'disponibili', 'vista']) ?>
        <label>Ordina <select name="ordina" data-autosubmit><?php foreach (Shop::SORTS as $k => $v): ?><option value="<?= e($k) ?>"<?= $sort === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach ?></select></label>
        <button class="btn btn-small" data-autosubmit-button>Applica</button>
      </form>
      <nav class="shop-views" aria-label="Vista">
        <?php foreach (Shop::VIEWS as $k => $v): ?><a href="<?= e($link(['vista' => $k, 'pagina' => ''])) ?>"<?= $display === $k ? ' aria-current="true"' : '' ?>><?= e($v) ?></a><?php endforeach ?>
      </nav>
    </div>

    <?php if (!$products): ?>
      <p class="muted">Nessun prodotto corrisponde alla ricerca.</p>
    <?php elseif ($display === 'compact'): ?>
      <table class="shop-table">
        <thead><tr><th>Prodotto</th><th>Prezzo</th><th>Disponibilità</th></tr></thead>
        <tbody>
        <?php foreach ($products as $p): [$cls, $label] = Shop::stockLabel($p); ?>
          <tr><td><a href="<?= e(Shop::url($p)) ?>"><?= e($p['name']) ?></a></td><td><?= Shop::priceHtml($p) ?></td><td><span class="stock stock-<?= e($cls) ?>"><?= e($label) ?></span></td></tr>
        <?php endforeach ?>
        </tbody>
      </table>
    <?php else: ?>
      <div class="p-<?= $display === 'list' ? 'list' : 'grid' ?>"><?php foreach ($products as $p): ?><?= Shop::card($p) ?><?php endforeach ?></div>
    <?php endif ?>

    <?php if ($pages > 1): ?>
    <nav class="pagination mono" aria-label="Paginazione">
      <?php for ($i = 1; $i <= $pages; $i++): ?>
        <a href="<?= e($link(['pagina' => $i > 1 ? $i : ''])) ?>"<?= $i === $page ? ' aria-current="page"' : '' ?>><?= sprintf('%02d', $i) ?></a>
      <?php endfor ?>
    </nav>
    <?php endif ?>
  </div>
</div>
