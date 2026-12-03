<?php
/** Modulo shop: carrello. @var array $t totali (Cart::totals) @var ?string $flash @var string $flashType */
use GF\Core\Csrf;
use GF\Core\View;
use GF\Modules\Shop;
?>
<?= View::partial('partials/page-hero', ['title' => 'Carrello', 'kicker' => 'Negozio', 'intro' => null]) ?>
<div class="wrap section-tight">
  <?php if ($flash): ?><p class="shop-notice is-<?= e($flashType) ?>" role="status"><?= e($flash) ?></p><?php endif ?>
  <?php foreach (array_unique($t['notices']) as $n): ?><p class="shop-notice is-error"><?= e($n) ?></p><?php endforeach ?>
  <?php if (!$t['lines']): ?>
    <p class="muted">Il carrello è vuoto. <a href="/negozio/">Vai al negozio</a></p>
  <?php else: ?>
  <div class="cart">
    <form method="post" action="/carrello/" class="cart-form">
      <?= Csrf::field() ?>
      <p class="cart-update"><button class="btn btn-small" name="update" value="1">Aggiorna il carrello</button></p>
      <table class="shop-table cart-table">
        <thead><tr><th>Prodotto</th><th>Prezzo</th><th>Quantità</th><th>Totale</th><th><span class="sr-only">Rimuovi</span></th></tr></thead>
        <tbody>
        <?php foreach ($t['lines'] as $l): ?>
          <tr>
            <td><a href="<?= e(Shop::url($l['product'])) ?>"><?= e($l['product']['name']) ?></a><?php if ($l['variant']): ?><br><span class="muted"><?= e($l['variant']['label']) ?></span><?php endif ?></td>
            <td><?= e(Shop::money($l['unit'])) ?></td>
            <td><input type="number" name="qty[<?= e($l['key']) ?>]" value="<?= (int) $l['qty'] ?>" min="0" max="<?= \GF\Modules\Cart::maxQty($l['product'], $l['variant']) ?>" class="cart-qty" aria-label="Quantità di <?= e($l['product']['name']) ?>"></td>
            <td><?= e(Shop::money($l['total'])) ?></td>
            <td><button class="cart-remove" name="remove" value="<?= e($l['key']) ?>" aria-label="Togli <?= e($l['product']['name']) ?>">×</button></td>
          </tr>
        <?php endforeach ?>
        </tbody>
      </table>
    </form>
    <aside class="cart-side" aria-label="Riepilogo">
      <form method="post" action="/carrello/" class="cart-coupon">
        <?= Csrf::field() ?>
        <?php if ($t['coupon']): ?>
          <p>Codice <strong class="mono"><?= e($t['coupon']['code']) ?></strong> applicato. <button class="link-button" name="coupon_remove" value="1">Togli</button></p>
        <?php else: ?>
          <label>Codice sconto <input name="coupon" maxlength="50" autocomplete="off"></label> <button class="btn btn-small">Applica</button>
        <?php endif ?>
      </form>
      <dl class="cart-totals">
        <dt>Subtotale</dt><dd><?= e(Shop::money($t['subtotal'])) ?></dd>
        <?php if ($t['discount']): ?><dt>Sconto</dt><dd>−<?= e(Shop::money($t['discount'])) ?></dd><?php endif ?>
        <?php if (($t['coupon']['type'] ?? '') === 'free_shipping'): ?><dt>Spedizione</dt><dd>Gratuita</dd><?php endif ?>
        <dt class="cart-total">Totale prodotti</dt><dd class="cart-total"><?= e(Shop::money($t['subtotal'] - $t['discount'])) ?></dd>
      </dl>
      <p class="muted"><?= $t['incl'] ? 'Prezzi IVA inclusa.' : 'Prezzi IVA esclusa: l’IVA si aggiunge alla cassa.' ?><?= $t['needsShipping'] ? ' Spedizione calcolata alla cassa.' : '' ?></p>
      <p><a class="btn btn-primary" href="/cassa/">Procedi all’ordine</a></p>
    </aside>
  </div>
  <?php endif ?>
</div>
