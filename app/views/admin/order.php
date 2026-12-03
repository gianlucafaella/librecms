<?php
use GF\Core\Csrf;
use GF\Modules\Orders;
use GF\Modules\Payments;
use GF\Modules\Shop;
/** @var array $o ordine @var array $items righe @var array $downloads link di download */
$billing = Orders::address(json_data($o['billing']));
$shipping = Orders::address(json_data($o['shipping']));
$dt = fn (?string $d) => $d ? date('d/m/Y H:i', strtotime($d)) : '—';
?>
<p class="actions"><a href="/admin/ordini">← Ordini</a> · <a href="/ordine/<?= e($o['token']) ?>/" target="_blank" rel="noopener">Pagina del cliente ↗</a></p>
<div class="grid">
  <section>
    <h2>Stato: <?= e(Orders::STATUSES[$o['status']] ?? $o['status']) ?></h2>
    <p>Creato il <?= e($dt($o['created_at'])) ?> · Pagamento: <?= e(Payments::METHODS[$o['payment_method'] ?? ''] ?? '—') ?>
      <?= $o['paid_at'] ? ' · pagato il ' . e($dt($o['paid_at'])) : '' ?><?= $o['payment_ref'] ? ' · rif. <span class="mono">' . e($o['payment_ref']) . '</span>' : '' ?></p>
    <p><a href="mailto:<?= e($o['email']) ?>"><?= e($o['email']) ?></a><?= $o['phone'] ? ' · ' . e($o['phone']) : '' ?></p>
    <?php if ($o['notes']): ?><p><strong>Note del cliente:</strong> <?= nl2br(e($o['notes'])) ?></p><?php endif ?>
  </section>
  <section><h2>Fatturazione</h2><p><?= implode('<br>', array_map('e', $billing)) ?></p></section>
  <?php if ($shipping): ?><section><h2>Spedizione</h2><p><?= implode('<br>', array_map('e', $shipping)) ?><br><span class="hint"><?= e((string) $o['shipping_method']) ?></span></p></section><?php endif ?>
</div>

<table class="table table-compact">
  <thead><tr><th>Prodotto</th><th>SKU</th><th>Quantità</th><th>Prezzo</th><th>IVA</th><th>Totale</th></tr></thead>
  <tbody>
  <?php foreach ($items as $i): ?>
    <tr><td><?= e($i['name']) ?><?= $i['variant_label'] ? ' — ' . e($i['variant_label']) : '' ?><?= $i['digital'] ? ' <span class="hint">digitale</span>' : '' ?></td>
      <td class="mono"><?= e((string) ($i['sku'] ?? '')) ?></td><td><?= (int) $i['qty'] ?></td><td><?= e(Shop::money((int) $i['unit_price'])) ?></td>
      <td><?= e(rtrim(rtrim(number_format((int) $i['tax_rate'] / 100, 2, ',', ''), '0'), ',')) ?>%</td><td><?= e(Shop::money((int) $i['total'])) ?></td></tr>
  <?php endforeach ?>
  </tbody>
</table>
<p>Subtotale <?= e(Shop::money((int) $o['subtotal'])) ?>
  <?= $o['discount'] ? ' · sconto ' . e((string) $o['coupon_code']) . ' −' . e(Shop::money((int) $o['discount'])) : '' ?>
  <?= $o['shipping_method'] ? ' · spedizione ' . e(Shop::money((int) $o['shipping_total'])) : '' ?>
  · IVA <?= e(Shop::money((int) $o['tax_total'])) ?><?= $o['prices_include_tax'] ? ' (inclusa)' : '' ?> · <strong>Totale <?= e(Shop::money((int) $o['total'])) ?></strong></p>

<?php if ($downloads): ?>
<h2>Download</h2>
<ul><?php foreach ($downloads as $d): ?><li><?= e($d['name']) ?>: <?= (int) $d['downloads'] ?><?= $d['max_downloads'] !== null ? ' / ' . (int) $d['max_downloads'] : '' ?> download<?= $d['expires_at'] ? ', scade il ' . e($dt($d['expires_at'])) : '' ?></li><?php endforeach ?></ul>
<?php endif ?>

<?php if (in_array($o['status'], ['pending', 'on-hold', 'failed'], true)): ?>
<form method="post" action="/admin/ordini/<?= (int) $o['id'] ?>" class="actions" data-confirm="Confermi di aver ricevuto <?= e(Shop::money((int) $o['total'])) ?> per l’ordine <?= e((string) $o['number']) ?>?">
  <?= Csrf::field() ?><input type="hidden" name="action" value="paid">
  <button class="btn btn-primary btn-small">Segna come pagato</button>
  <span class="hint">Per bonifici ricevuti: l’ordine passa «in lavorazione» (o «completato» se solo digitale) e il cliente riceve l’email.</span>
</form>
<?php endif ?>

<?php if (in_array($o['status'], ['processing', 'on-hold', 'shipped'], true) && $shipping): ?>
<form method="post" action="/admin/ordini/<?= (int) $o['id'] ?>" class="form">
  <?= Csrf::field() ?><input type="hidden" name="action" value="ship">
  <fieldset class="repeat">
    <legend><?= $o['status'] === 'shipped' ? 'Correggi il tracking' : 'Spedisci e invia il tracking' ?></legend>
    <div class="grid">
      <label class="field">Corriere <input name="carrier" list="carriers" value="<?= e((string) $o['tracking_carrier']) ?>" maxlength="100" required></label>
      <datalist id="carriers"><?php foreach (array_keys(Orders::CARRIERS) as $c): ?><option value="<?= e($c) ?>"><?php endforeach ?></datalist>
      <label class="field">Numero di spedizione <input name="number" value="<?= e((string) $o['tracking_number']) ?>" maxlength="100" class="mono" required></label>
      <label class="field">Link di tracciamento <span class="hint">(vuoto = automatico per i corrieri in elenco)</span>
        <input name="url" type="url" value="<?= e((string) $o['tracking_url']) ?>" maxlength="500"></label>
    </div>
    <p><button class="btn btn-small"><?= $o['status'] === 'shipped' ? 'Salva' : 'Segna come spedito' ?></button></p>
  </fieldset>
</form>
<?php endif ?>

<form method="post" action="/admin/ordini/<?= (int) $o['id'] ?>" class="actions">
  <?= Csrf::field() ?><input type="hidden" name="action" value="status">
  <label class="field">Cambia stato
    <select name="status"><?php foreach (Orders::STATUSES as $k => $v): ?><option value="<?= e($k) ?>"<?= $o['status'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach ?></select></label>
  <button class="btn btn-small">Aggiorna</button>
  <span class="hint">Annullato, rimborsato e fallito restituiscono la merce al magazzino. Il rimborso del denaro si fa su Stripe, PayPal o in banca.</span>
</form>
