<?php
/** Modulo shop: pagina pubblica dell'ordine (link con token). @var array $o @var array $items @var bool $canPay @var string $notice @var array $downloads */
use GF\Core\View;
use GF\Modules\Orders;
use GF\Modules\Payments;
use GF\Modules\Shop;
use GF\Repositories\Settings;

$billing = Orders::address(json_data($o['billing']));
$shipping = Orders::address(json_data($o['shipping']));
?>
<?= View::partial('partials/page-hero', ['title' => 'Ordine ' . $o['number'], 'kicker' => 'Grazie per l’ordine', 'intro' => null]) ?>
<div class="wrap section-tight order">
  <p class="order-status">Stato: <strong><?= e(Orders::STATUSES[$o['status']] ?? $o['status']) ?></strong> · <?= e(date('d/m/Y H:i', strtotime($o['created_at']))) ?></p>
  <p class="muted">Conserva questo indirizzo: è il link privato per seguire l’ordine.</p>
  <?php if ($o['payment_method']): ?><p>Pagamento: <?= e(Payments::METHODS[$o['payment_method']] ?? $o['payment_method']) ?><?= $o['paid_at'] ? ' — ricevuto il ' . e(date('d/m/Y', strtotime($o['paid_at']))) : '' ?></p><?php endif ?>
  <?php if ($notice === 'errore' && $o['status'] === 'pending'): ?>
    <p class="shop-notice is-error" role="alert">Non è stato possibile avviare il pagamento. Riprova tra qualche istante.</p>
  <?php elseif ($notice === 'ok' && $o['status'] === 'pending'): ?>
    <p class="shop-notice" role="status">Stiamo ricevendo la conferma del pagamento: aggiorna la pagina tra qualche istante.</p>
  <?php endif ?>
  <?php if ($canPay): ?>
    <form method="post" action="/ordine/<?= e($o['token']) ?>/paga/"><button class="btn btn-primary">Paga ora con <?= e(Payments::METHODS[$o['payment_method']]) ?></button></form>
  <?php endif ?>
  <?php if ($o['payment_method'] === 'bank' && $o['status'] === 'on-hold'): ?>
    <section class="shop-box order-bank">
      <h2>Coordinate per il bonifico</h2>
      <dl>
        <dt>Intestatario</dt><dd><?= e(Settings::get('shop_bank_holder')) ?></dd>
        <dt>IBAN</dt><dd class="mono"><?= e(trim(chunk_split(Settings::get('shop_bank_iban'), 4, ' '))) ?></dd>
        <?php if (Settings::get('shop_bank_bic') !== ''): ?><dt>BIC/SWIFT</dt><dd class="mono"><?= e(Settings::get('shop_bank_bic')) ?></dd><?php endif ?>
        <?php if (Settings::get('shop_bank_name') !== ''): ?><dt>Banca</dt><dd><?= e(Settings::get('shop_bank_name')) ?></dd><?php endif ?>
        <dt>Importo</dt><dd><?= e(Shop::money((int) $o['total'])) ?></dd>
        <dt>Causale</dt><dd>Ordine <?= e($o['number']) ?></dd>
      </dl>
      <?php if (Settings::get('shop_bank_note') !== ''): ?><p><?= nl2br(e(Settings::get('shop_bank_note'))) ?></p><?php endif ?>
      <p class="muted">L’ordine viene preparato quando riceviamo il bonifico.</p>
    </section>
  <?php endif ?>
  <?php if ($o['tracking_number']): ?>
    <section class="shop-box order-bank">
      <h2>Spedizione</h2>
      <p><?= e((string) $o['tracking_carrier']) ?> · numero <span class="mono"><?= e($o['tracking_number']) ?></span>
        <?php if ($o['tracking_url']): ?> · <a href="<?= e($o['tracking_url']) ?>" target="_blank" rel="noopener nofollow">Segui la spedizione</a><?php endif ?></p>
    </section>
  <?php endif ?>
  <?php if ($downloads && in_array($o['status'], ['processing', 'shipped', 'completed'], true)): ?>
    <section class="shop-box order-bank">
      <h2>I tuoi download</h2>
      <ul>
      <?php foreach ($downloads as $d): $left = $d['max_downloads'] === null ? null : max(0, (int) $d['max_downloads'] - (int) $d['downloads']); ?>
        <li><a href="/download/<?= e($d['token']) ?>/" rel="nofollow"><?= e($d['name']) ?></a>
          <span class="muted"><?= $left === null ? '' : $left . ' download rimast' . ($left === 1 ? 'o' : 'i') ?><?= $d['expires_at'] ? ($left === null ? '' : ', ') . 'fino al ' . e(date('d/m/Y', strtotime($d['expires_at']))) : '' ?></span></li>
      <?php endforeach ?>
      </ul>
    </section>
  <?php endif ?>
  <table class="shop-table">
    <thead><tr><th>Prodotto</th><th>Quantità</th><th class="num">Totale</th></tr></thead>
    <tbody>
    <?php foreach ($items as $i): ?>
      <tr><td><?= e($i['name']) ?><?= $i['variant_label'] ? ' — ' . e($i['variant_label']) : '' ?></td><td><?= (int) $i['qty'] ?></td><td class="num"><?= e(Shop::money((int) $i['total'])) ?></td></tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <dl class="cart-totals">
    <dt>Subtotale</dt><dd><?= e(Shop::money((int) $o['subtotal'])) ?></dd>
    <?php if ($o['discount']): ?><dt>Sconto <span class="mono"><?= e((string) $o['coupon_code']) ?></span></dt><dd>−<?= e(Shop::money((int) $o['discount'])) ?></dd><?php endif ?>
    <?php if ($o['shipping_method']): ?><dt>Spedizione (<?= e($o['shipping_method']) ?>)</dt><dd><?= e($o['shipping_total'] ? Shop::money((int) $o['shipping_total']) : 'Gratuita') ?></dd><?php endif ?>
    <?php if (!$o['prices_include_tax']): ?><dt>IVA</dt><dd><?= e(Shop::money((int) $o['tax_total'])) ?></dd><?php endif ?>
    <dt class="cart-total">Totale</dt><dd class="cart-total"><?= e(Shop::money((int) $o['total'])) ?></dd>
    <?php if ($o['prices_include_tax'] && $o['tax_total']): ?><dt class="muted">di cui IVA</dt><dd class="muted"><?= e(Shop::money((int) $o['tax_total'])) ?></dd><?php endif ?>
  </dl>
  <div class="order-addresses">
    <section><h2>Fatturazione</h2><p><?= implode('<br>', array_map('e', $billing)) ?></p></section>
    <?php if ($shipping): ?><section><h2>Spedizione</h2><p><?= implode('<br>', array_map('e', $shipping)) ?></p></section><?php endif ?>
  </div>
</div>
