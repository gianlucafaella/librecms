<?php
/** Modulo shop: richiesta di una nuova password (senza token) o scelta della nuova password (con il token del link). @var ?string $token */
use GF\Core\Csrf;
use GF\Core\View;
use GF\Modules\Customers;
?>
<?= View::partial('partials/page-hero', ['title' => $token ? 'Nuova password' : 'Password dimenticata', 'kicker' => 'Account', 'intro' => null]) ?>
<div class="wrap section-tight account">
  <?php if ($flash): ?><p class="shop-notice is-<?= e($flashType) ?>" role="status"><?= e($flash) ?></p><?php endif ?>
  <?php if ($token === null): ?>
  <form method="post" action="/account/password/" class="shop-box">
    <?= Csrf::field() ?>
    <p>Indica l’email dell’account: ti inviamo un link per scegliere una nuova password.</p>
    <label class="shop-field">Email <input type="email" name="email" required autocomplete="email"></label>
    <p><button class="btn btn-primary">Invia il link</button> <a href="/account/">Torna all’accesso</a></p>
  </form>
  <?php else: ?>
  <form method="post" action="/account/password/<?= e($token) ?>/" class="shop-box">
    <?= Csrf::field() ?>
    <label class="shop-field">Nuova password <span class="muted">(almeno <?= Customers::MIN_PASSWORD ?> caratteri)</span>
      <input type="password" name="password" required minlength="<?= Customers::MIN_PASSWORD ?>" autocomplete="new-password"></label>
    <label class="shop-field">Ripeti la password <input type="password" name="password2" required autocomplete="new-password"></label>
    <p><button class="btn btn-primary">Salva la password</button></p>
  </form>
  <?php endif ?>
</div>
