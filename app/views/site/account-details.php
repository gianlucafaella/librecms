<?php
/** Modulo shop: dati del cliente e indirizzi salvati, eliminazione dell'account. @var array $me */
use GF\Core\Csrf;
use GF\Core\View;
use GF\Modules\Cart;

$b = json_data($me['billing']) ?: [];
$s = json_data($me['shipping']) ?: [];
$fields = function (string $p, array $a): string {
    $in = fn (string $k, string $label, string $ac = '') => '<label>' . $label . ' <input name="' . $p . $k . '" value="' . e((string) ($a[$k] ?? '')) . '"' . ($ac ? ' autocomplete="' . $ac . '"' : '') . '></label>';
    $sel = '<select name="' . $p . 'country">';
    foreach (Cart::COUNTRIES as $code => $label) {
        $sel .= '<option value="' . e($code) . '"' . ($code === ($a['country'] ?? Cart::storeCountry()) ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return '<div class="shop-grid">' . $in('name', 'Nome e cognome', 'name') . $in('company', 'Azienda') . $in('tax_code', 'Codice fiscale o partita IVA')
        . '<label>Paese ' . $sel . '</select></label>' . '<label class="span-2">Indirizzo <input name="' . $p . 'address" value="' . e((string) ($a['address'] ?? '')) . '" autocomplete="street-address"></label>'
        . $in('postcode', 'CAP', 'postal-code') . $in('city', 'Città', 'address-level2') . $in('province', 'Provincia', 'address-level1') . '</div>';
};
?>
<?= View::partial('partials/page-hero', ['title' => 'I miei dati', 'kicker' => 'Account', 'intro' => null]) ?>
<div class="wrap section-tight account">
  <?php if ($flash): ?><p class="shop-notice is-<?= e($flashType) ?>" role="status"><?= e($flash) ?></p><?php endif ?>
  <p class="actions"><a href="/account/">← I miei ordini</a> · <a href="/account/password/">Cambia password</a></p>
  <form method="post" action="/account/dati/">
    <?= Csrf::field() ?>
    <fieldset class="shop-box">
      <legend>Contatto</legend>
      <div class="shop-grid">
        <label>Nome <input name="name" value="<?= e($me['name']) ?>" required autocomplete="name" maxlength="190"></label>
        <label>Telefono <input type="tel" name="phone" value="<?= e((string) $me['phone']) ?>" autocomplete="tel" maxlength="40"></label>
        <label>Email <input value="<?= e($me['email']) ?>" disabled></label>
      </div>
    </fieldset>
    <fieldset class="shop-box"><legend>Indirizzo di fatturazione</legend><?= $fields('b_', $b) ?></fieldset>
    <fieldset class="shop-box"><legend>Indirizzo di spedizione</legend><?= $fields('s_', $s) ?></fieldset>
    <p><button class="btn btn-primary">Salva</button></p>
  </form>
  <form method="post" action="/account/" class="shop-box">
    <?= Csrf::field() ?><input type="hidden" name="action" value="delete">
    <h2>Elimina l’account</h2>
    <p class="muted">Cancella i tuoi dati di accesso e gli indirizzi salvati. Gli ordini restano registrati per gli obblighi fiscali.</p>
    <label class="shop-field">Password <input type="password" name="password" required autocomplete="current-password"></label>
    <p><button class="btn btn-small">Elimina l’account</button></p>
  </form>
</div>
