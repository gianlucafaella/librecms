<?php
/**
 * Modulo shop: scheda prodotto.
 * @var array $p @var array $variants @var array $images @var array $categories @var array $attrs @var array $related
 */
use GF\Modules\Shop;

[$cls, $label] = Shop::stockLabel($p);
?>
<article class="wrap section-tight product">
  <div class="product-media">
    <?php if ($images): ?>
      <img class="product-main" src="/media/<?= e($images[0]['path']) ?>" alt="<?= e((string) ($images[0]['alt'] ?: $p['name'])) ?>">
      <?php if (count($images) > 1): ?>
      <ul class="product-thumbs">
        <?php foreach ($images as $i => $img): ?><li><a href="/media/<?= e($img['path']) ?>"><img src="/media/<?= e($img['path']) ?>" alt="<?= e((string) ($img['alt'] ?: $p['name'] . ' — immagine ' . ($i + 1))) ?>" loading="lazy"></a></li><?php endforeach ?>
      </ul>
      <?php endif ?>
    <?php else: ?><span class="p-noimg product-main"></span><?php endif ?>
  </div>

  <div class="product-info">
    <h1 class="product-title"><?= e($p['name']) ?></h1>
    <p class="product-price"><?= Shop::priceHtml($p) ?></p>
    <p><span class="stock stock-<?= e($cls) ?>"><?= e($label) ?></span><?= $p['digital'] ? ' <span class="product-tag">Prodotto digitale</span>' : '' ?></p>
    <?php if ($p['excerpt']): ?><p class="lead"><?= e($p['excerpt']) ?></p><?php endif ?>

    <?php if ($p['in_stock']):
        $opts = []; // valori degli attributi presenti nelle varianti attive, nell'ordine del prodotto
        foreach ($attrs as $a) {
            $used = array_unique(array_map(fn ($v) => json_data($v['attrs'])[$a['name']] ?? null, $variants));
            $opts[$a['name']] = array_values(array_intersect($a['values'], $used));
        }
    ?>
    <form method="post" action="/carrello/aggiungi" class="add-to-cart" data-add-to-cart>
      <input type="hidden" name="product" value="<?= (int) $p['id'] ?>">
      <?php if ($variants): foreach ($opts as $name => $vals): ?>
      <label><?= e($name) ?> <select name="attr[<?= e($name) ?>]" required data-attr="<?= e($name) ?>"><option value="">Scegli…</option><?php foreach ($vals as $val): ?><option><?= e($val) ?></option><?php endforeach ?></select></label>
      <?php endforeach; endif ?>
      <label>Quantità <input type="number" name="qty" value="1" min="1" max="99" class="cart-qty"></label>
      <button class="btn btn-primary">Aggiungi al carrello</button>
      <p class="add-status muted" data-variant-status aria-live="polite"></p>
    </form>
    <?php if ($variants): ?><script type="application/json" data-variants><?= json_encode(array_map(fn ($v) => ['a' => json_data($v['attrs']), 'ok' => Shop::available($p, $v), 'max' => \GF\Modules\Cart::maxQty($p, $v),
        'text' => Shop::money(Shop::itemPrice($p, $v)[0]) . ' · ' . Shop::stockLabel($p, $v)[1]], $variants), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script><?php endif ?>
    <?php else: ?><p class="muted">Al momento non disponibile.</p><?php endif ?>

    <?php if ($variants): ?>
    <table class="shop-table product-variants">
      <caption class="sr-only">Varianti disponibili</caption>
      <thead><tr><th>Variante</th><th>Prezzo</th><th>Disponibilità</th></tr></thead>
      <tbody>
      <?php foreach ($variants as $v): [$price, $was] = Shop::itemPrice($p, $v); [$vc, $vl] = Shop::stockLabel($p, $v); ?>
        <tr><td><?= e($v['label']) ?></td>
          <td><span class="price"><?= $was !== null ? '<del>' . e(Shop::money($was)) . '</del> <ins>' . e(Shop::money($price)) . '</ins>' : e(Shop::money($price)) ?></span></td>
          <td><span class="stock stock-<?= e($vc) ?>"><?= e($vl) ?></span></td></tr>
      <?php endforeach ?>
      </tbody>
    </table>
    <?php endif ?>

    <dl class="product-meta">
      <?php if ($p['sku']): ?><dt>Codice</dt><dd class="mono"><?= e($p['sku']) ?></dd><?php endif ?>
      <?php if ($categories): ?><dt>Categorie</dt><dd><?= implode(', ', array_map(fn ($c) => '<a href="/negozio/categoria/' . e($c['slug']) . '/">' . e($c['name']) . '</a>', $categories)) ?></dd><?php endif ?>
      <?php foreach ($attrs as $a): ?><dt><?= e($a['name']) ?></dt><dd><?= e(implode(', ', $a['values'])) ?></dd><?php endforeach ?>
    </dl>
  </div>

  <?php if ($p['body']): ?><div class="prose product-body"><?= $p['body'] ?></div><?php endif ?>
</article>

<?php if ($related): ?>
<section class="wrap section-tight" aria-labelledby="p-related">
  <h2 id="p-related" class="eu-h2">Potrebbe interessarti</h2>
  <div class="p-grid"><?php foreach ($related as $r): ?><?= Shop::card($r) ?><?php endforeach ?></div>
</section>
<?php endif ?>
