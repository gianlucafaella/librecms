<?php
use GF\Core\Csrf;
use GF\Modules\Cart;
use GF\Modules\Shop;
/** @var array $rows coupon con il numero di utilizzi (ordini non annullati) */
?>
<p class="actions"><a href="/admin/negozio">← Negozio</a> · <a href="/admin/negozio/spedizioni">Spedizioni</a></p>
<form method="post" action="/admin/coupon" class="actions">
  <?= Csrf::field() ?>
  <label class="field">Nuovo codice <input name="code" required pattern="[A-Za-z0-9_\-]{2,50}" class="mono" placeholder="ESTATE10"></label>
  <button class="btn btn-small">Crea</button>
</form>
<?php if (!$rows): ?><p class="muted">Nessun coupon.</p><?php else: ?>
<table class="table">
  <thead><tr><th>Codice</th><th>Sconto</th><th>Utilizzi</th><th>Scadenza</th><th>Stato</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><a href="/admin/coupon/<?= (int) $r['id'] ?>" class="mono"><strong><?= e($r['code']) ?></strong></a></td>
      <td><?= e(match ($r['type']) { 'percent' => (int) $r['amount'] . '%', 'fixed' => Shop::money((int) $r['amount']), default => Cart::COUPON_TYPES[$r['type']] ?? $r['type'] }) ?></td>
      <td><?= (int) $r['uses'] ?><?= $r['usage_limit'] !== null ? ' / ' . (int) $r['usage_limit'] : '' ?></td>
      <td><?= $r['expires_at'] ? e(date('d/m/Y', strtotime($r['expires_at']))) : '—' ?></td>
      <td><span class="badge <?= $r['active'] ? 'published' : 'draft' ?>"><?= $r['active'] ? 'Attivo' : 'Non attivo' ?></span></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
<?php endif ?>
