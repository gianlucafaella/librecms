<?php
use GF\Core\Csrf;
use GF\Modules\Shop;
/** @var array $rows @var string $q */
?>
<form method="post" action="/admin/prodotti" class="actions">
  <?= Csrf::field() ?>
  <label class="field">Nuovo prodotto <input name="name" required placeholder="Nome del prodotto"></label>
  <button class="btn btn-small">Crea</button>
</form>
<p class="actions"><a href="/admin/prodotti/categorie">Categorie prodotto</a> · <a href="/negozio/" target="_blank" rel="noopener">Vedi il negozio ↗</a></p>
<form method="get" action="/admin/prodotti" class="actions">
  <label class="field">Cerca <input name="q" value="<?= e($q) ?>" placeholder="Nome o SKU"></label>
  <button class="btn btn-small">Cerca</button>
</form>
<?php if (!$rows): ?><p class="muted">Nessun prodotto.</p><?php else: ?>
<table class="table">
  <thead><tr><th>Nome</th><th>SKU</th><th>Prezzo</th><th>Magazzino</th><th>Stato</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): [$cls, $label] = Shop::stockLabel($r); ?>
    <tr>
      <td><a href="/admin/prodotti/<?= (int) $r['id'] ?>"><strong><?= e($r['name']) ?></strong></a><?= $r['digital'] ? ' <span class="hint">digitale</span>' : '' ?><?= $r['featured'] ? ' <span class="hint">★</span>' : '' ?></td>
      <td class="mono"><?= e((string) ($r['sku'] ?? '—')) ?></td>
      <td><?= Shop::priceHtml($r) ?></td>
      <td><?= $r['has_variants'] ? (int) $r['variants'] . ' varianti · ' : '' ?><?= e($label) ?><?= !$r['has_variants'] && $r['manage_stock'] ? ' (' . (int) $r['stock'] . ')' : '' ?></td>
      <td><span class="badge <?= $r['status'] === 'published' ? 'published' : 'draft' ?>"><?= $r['status'] === 'published' ? 'Pubblicato' : 'Bozza' ?></span></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
<?php endif ?>
