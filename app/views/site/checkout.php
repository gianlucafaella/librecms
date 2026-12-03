<?php
/**
 * Modulo shop: cassa. Senza JS i totali si aggiornano con «Aggiorna i totali» (primo pulsante: è quello di Invio).
 * @var array $t totali (Cart::totals) @var array $f dati del modulo @var array $errors @var ?array $me cliente connesso
 */
use GF\Core\Csrf;
use GF\Core\View;
use GF\Modules\Cart;
use GF\Modules\Shop;
use GF\Repositories\Content;

$countries = function (string $name, string $value): string {
    $h = '<select name="' . e($name) . '" autocomplete="country" data-recalc>';
    foreach (Cart::COUNTRIES as $code => $label) {
        $h .= '<option value="' . e($code) . '"' . ($code === $value ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return $h . '</select>';
};
$terms = Content::page('condizioni-di-vendita');
?>
<?= View::partial('partials/page-hero', ['title' => 'Cassa', 'kicker' => 'Negozio', 'intro' => null]) ?>
<div class="wrap section-tight">
  <?php if ($errors): ?>
  <div class="shop-notice is-error" role="alert"><ul><?php foreach (array_unique($errors) as $er): ?><li><?= e($er) ?></li><?php endforeach ?></ul></div>
  <?php endif ?>
  <p class="muted"><?= $me ? 'Connesso come ' . e($me['email']) . ' · <a href="/account/">Il mio account</a>' : 'Hai un account? <a href="/account/">Accedi</a> per ritrovare l’ordine e i tuoi indirizzi.' ?></p>
  <form method="post" action="/cassa/" class="checkout" data-checkout>
    <?= Csrf::field() ?>
    <div class="checkout-fields">
      <fieldset class="shop-box">
        <legend>Dati di fatturazione</legend>
        <div class="shop-grid">
          <label>Email <input type="email" name="email" value="<?= e($f['email']) ?>" required autocomplete="email"></label>
          <label>Telefono <span class="muted">(facoltativo)</span><input type="tel" name="phone" value="<?= e($f['phone']) ?>" autocomplete="tel"></label>
          <label>Nome e cognome <input name="name" value="<?= e($f['name']) ?>" required autocomplete="name"></label>
          <label>Azienda <span class="muted">(facoltativo)</span><input name="company" value="<?= e($f['company']) ?>" autocomplete="organization"></label>
          <label>Codice fiscale o partita IVA <span class="muted">(facoltativo)</span><input name="tax_code" value="<?= e($f['tax_code']) ?>"></label>
          <label>Paese <?= $countries('country', $f['country']) ?></label>
          <label class="span-2">Indirizzo <input name="address" value="<?= e($f['address']) ?>" autocomplete="street-address"<?= $t['needsShipping'] ? ' required' : '' ?>></label>
          <label>CAP <input name="postcode" value="<?= e($f['postcode']) ?>" autocomplete="postal-code"<?= $t['needsShipping'] ? ' required' : '' ?>></label>
          <label>Città <input name="city" value="<?= e($f['city']) ?>" autocomplete="address-level2"<?= $t['needsShipping'] ? ' required' : '' ?>></label>
          <label>Provincia <input name="province" value="<?= e($f['province']) ?>" autocomplete="address-level1"></label>
        </div>
      </fieldset>
      <?php if ($t['needsShipping']): ?>
      <label class="shop-check"><input type="checkbox" name="ship_different" value="1" data-recalc data-toggle="ship-to"<?= $f['ship_different'] ? ' checked' : '' ?>> Spedisci a un indirizzo diverso</label>
      <fieldset class="shop-box" id="ship-to">
        <legend>Indirizzo di spedizione</legend>
        <div class="shop-grid">
          <label>Nome e cognome <input name="s_name" value="<?= e($f['s_name']) ?>" autocomplete="shipping name"></label>
          <label>Paese <?= $countries('s_country', $f['s_country']) ?></label>
          <label class="span-2">Indirizzo <input name="s_address" value="<?= e($f['s_address']) ?>" autocomplete="shipping street-address"></label>
          <label>CAP <input name="s_postcode" value="<?= e($f['s_postcode']) ?>" autocomplete="shipping postal-code"></label>
          <label>Città <input name="s_city" value="<?= e($f['s_city']) ?>" autocomplete="shipping address-level2"></label>
          <label>Provincia <input name="s_province" value="<?= e($f['s_province']) ?>" autocomplete="shipping address-level1"></label>
        </div>
      </fieldset>
      <?php endif ?>
      <label class="shop-field">Note sull’ordine <span class="muted">(facoltative)</span><textarea name="notes" rows="3" maxlength="1000"><?= e($f['notes']) ?></textarea></label>
    </div>

    <aside class="checkout-summary shop-box" aria-label="Il tuo ordine">
      <h2>Il tuo ordine</h2>
      <table class="shop-table">
        <tbody>
        <?php foreach ($t['lines'] as $l): ?>
          <tr><td><?= e($l['product']['name']) ?><?= $l['variant'] ? ' — ' . e($l['variant']['label']) : '' ?> × <?= (int) $l['qty'] ?></td><td class="num"><?= e(Shop::money($l['total'])) ?></td></tr>
        <?php endforeach ?>
        </tbody>
      </table>
      <dl class="cart-totals">
        <dt>Subtotale</dt><dd><?= e(Shop::money($t['subtotal'])) ?></dd>
        <?php if ($t['discount']): ?><dt>Sconto <span class="mono"><?= e($t['coupon']['code']) ?></span></dt><dd>−<?= e(Shop::money($t['discount'])) ?></dd><?php endif ?>
        <?php if ($t['needsShipping']): ?><dt>Spedizione</dt><dd><?= $t['rate'] ? e($t['shipping'] ? Shop::money($t['shipping']) : 'Gratuita') : '—' ?></dd><?php endif ?>
        <?php if (!$t['incl']): ?><dt>IVA</dt><dd><?= e(Shop::money($t['tax'])) ?></dd><?php endif ?>
        <dt class="cart-total">Totale</dt><dd class="cart-total"><?= e(Shop::money($t['total'])) ?></dd>
        <?php if ($t['incl'] && $t['tax']): ?><dt class="muted">di cui IVA</dt><dd class="muted"><?= e(Shop::money($t['tax'])) ?></dd><?php endif ?>
      </dl>
      <?php if ($t['needsShipping']): ?>
      <fieldset class="checkout-rates">
        <legend>Spedizione</legend>
        <?php if (!$t['rates']): ?><p class="muted">Nessuna spedizione disponibile per il paese scelto.</p><?php endif ?>
        <?php foreach ($t['rates'] as $r): ?>
        <label class="shop-check"><input type="radio" name="rate" value="<?= (int) $r['id'] ?>" data-recalc<?= $t['rate'] && (int) $t['rate']['id'] === (int) $r['id'] ? ' checked' : '' ?>>
          <?= e($r['name']) ?> — <?= e($r['cost'] && ($t['coupon']['type'] ?? '') !== 'free_shipping' ? Shop::money((int) $r['cost']) : 'gratuita') ?></label>
        <?php endforeach ?>
      </fieldset>
      <?php endif ?>
      <?php if ($t['total'] > 0): ?>
      <fieldset class="checkout-rates">
        <legend>Pagamento</legend>
        <?php if (!$methods): ?><p class="muted">Il negozio non ha ancora attivato i pagamenti.</p><?php endif ?>
        <?php foreach ($methods as $k => $name): ?>
        <label class="shop-check"><input type="radio" name="payment" value="<?= e($k) ?>"<?= $f['payment'] === $k ? ' checked' : '' ?> required> <?= e($name) ?></label>
        <?php endforeach ?>
        <?php if (isset($methods['bank'])): ?><p class="muted">Con il bonifico ricevi le coordinate bancarie dopo l’ordine; la merce resta riservata in attesa del pagamento.</p><?php endif ?>
      </fieldset>
      <?php endif ?>
      <label class="shop-check"><input type="checkbox" name="terms" value="1"<?= $f['terms'] ? ' checked' : '' ?> required>
        <span>Ho letto e accetto <?= $terms ? 'le <a href="/condizioni-di-vendita/" target="_blank" rel="noopener">condizioni di vendita</a> e ' : '' ?>l’<a href="/privacy-policy/" target="_blank" rel="noopener">informativa privacy</a>.</span></label>
      <p class="checkout-buttons">
        <button class="btn btn-small" name="action" value="update" data-update formnovalidate>Aggiorna i totali</button>
        <button class="btn btn-primary" name="action" value="order">Effettua l’ordine</button>
      </p>
    </aside>
  </form>
</div>
