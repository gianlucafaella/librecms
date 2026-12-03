<?php
/**
 * Modulo shop: area cliente. Ospite: accesso e registrazione. Cliente: ordini, download, dati.
 * @var ?array $me @var array $orders @var array $downloads @var ?string $flash @var string $flashType @var bool $mailReady
 */
use GF\Core\Csrf;
use GF\Core\View;
use GF\Modules\Customers;
use GF\Modules\Orders;
use GF\Modules\Shop;
?>
<?= View::partial('partials/page-hero', ['title' => $me ? 'Ciao ' . $me['name'] : 'Il mio account', 'kicker' => 'Negozio', 'intro' => null]) ?>
<div class="wrap section-tight account">
  <?php if ($flash): ?><p class="shop-notice is-<?= e($flashType) ?>" role="status"><?= e($flash) ?></p><?php endif ?>
  <?php if (!$me): ?>
  <div class="account-forms">
    <form method="post" action="/account/" class="shop-box">
      <h2>Accedi</h2>
      <?= Csrf::field() ?><input type="hidden" name="action" value="login">
      <label class="shop-field">Email <input type="email" name="email" required autocomplete="email"></label>
      <label class="shop-field">Password <input type="password" name="password" required autocomplete="current-password"></label>
      <p><button class="btn btn-primary">Accedi</button> <a href="/account/password/">Password dimenticata?</a></p>
    </form>
    <form method="post" action="/account/" class="shop-box">
      <h2>Crea un account</h2>
      <?php if (!$mailReady): ?>
        <p class="muted">La registrazione sarà disponibile a breve. Puoi comunque acquistare come ospite.</p>
      <?php else: ?>
      <p class="muted">Per ritrovare ordini, download e indirizzi. Puoi sempre acquistare anche senza account.</p>
      <?= Csrf::field() ?><input type="hidden" name="action" value="register">
      <label class="shop-field">Nome e cognome <input name="name" required autocomplete="name" maxlength="190"></label>
      <label class="shop-field">Email <input type="email" name="email" required autocomplete="email"></label>
      <label class="shop-field">Password <span class="muted">(almeno <?= Customers::MIN_PASSWORD ?> caratteri)</span>
        <input type="password" name="password" required minlength="<?= Customers::MIN_PASSWORD ?>" autocomplete="new-password"></label>
      <label class="shop-check"><input type="checkbox" name="privacy" value="1" required> <span>Ho letto l’<a href="/privacy-policy/" target="_blank" rel="noopener">informativa privacy</a>.</span></label>
      <p><button class="btn">Registrati</button></p>
      <?php endif ?>
    </form>
  </div>
  <?php else: ?>
  <p class="actions"><a href="/account/dati/">I miei dati e indirizzi</a> · <a href="/negozio/">Torna al negozio</a></p>
  <h2>I miei ordini</h2>
  <?php if (!$orders): ?><p class="muted">Non hai ancora ordini.</p><?php else: ?>
  <table class="shop-table">
    <thead><tr><th>Ordine</th><th>Data</th><th>Stato</th><th class="num">Totale</th></tr></thead>
    <tbody>
    <?php foreach ($orders as $o): ?>
      <tr><td><a href="/ordine/<?= e($o['token']) ?>/"><?= e((string) $o['number']) ?></a></td><td><?= e(date('d/m/Y', strtotime($o['created_at']))) ?></td>
        <td><?= e(Orders::STATUSES[$o['status']] ?? $o['status']) ?><?= $o['tracking_number'] ? ' · ' . e($o['tracking_carrier'] . ' ' . $o['tracking_number']) : '' ?></td>
        <td class="num"><?= e(Shop::money((int) $o['total'])) ?></td></tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>
  <?php if ($downloads): ?>
  <h2>I miei download</h2>
  <ul>
  <?php foreach ($downloads as $d): $gone = ($d['max_downloads'] !== null && (int) $d['downloads'] >= (int) $d['max_downloads']) || ($d['expires_at'] && strtotime($d['expires_at']) < time()); ?>
    <li><?= $gone ? e($d['name']) . ' <span class="muted">(non più disponibile)</span>' : '<a href="/download/' . e($d['token']) . '/" rel="nofollow">' . e($d['name']) . '</a>' ?>
      <span class="muted">· ordine <?= e((string) $d['number']) ?></span></li>
  <?php endforeach ?>
  </ul>
  <?php endif ?>
  <form method="post" action="/account/"><?= Csrf::field() ?><input type="hidden" name="action" value="logout"><button class="btn btn-small">Esci</button></form>
  <?php endif ?>
</div>
