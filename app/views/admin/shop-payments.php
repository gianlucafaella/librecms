<?php
use GF\Core\Csrf;
use GF\Modules\Payments;
use GF\Modules\Stripe;
/** @var array $s impostazioni @var string $smode modalità Stripe (test/live) @var string $pmode modalità PayPal (sandbox/live) */
$on = fn (string $m) => ($s["shop_pay_$m"] ?? '') === '1' ? ' checked' : '';
$state = fn (string $m) => Payments::ready($m) ? '<span class="badge published">configurato</span>' : '<span class="badge draft">da configurare</span>';
?>
<p class="actions"><a href="/admin/negozio">← Negozio</a></p>
<form method="post" action="/admin/negozio/pagamenti" class="form" autocomplete="off">
  <?= Csrf::field() ?>
  <fieldset class="repeat">
    <legend>Bonifico bancario <?= $state('bank') ?></legend>
    <label class="check"><input type="checkbox" name="pay_bank" value="1"<?= $on('bank') ?>> Accetta bonifici</label>
    <p class="hint">L’ordine resta «in sospeso» con la merce riservata; quando ricevi il bonifico segna l’ordine come pagato.</p>
    <div class="grid">
      <label class="field">Intestatario <input name="bank_holder" value="<?= e($s['shop_bank_holder'] ?? '') ?>" maxlength="120"></label>
      <label class="field">IBAN <input name="bank_iban" value="<?= e($s['shop_bank_iban'] ?? '') ?>" maxlength="40" class="mono"></label>
      <label class="field">BIC/SWIFT <span class="hint">(facoltativo)</span><input name="bank_bic" value="<?= e($s['shop_bank_bic'] ?? '') ?>" maxlength="11" class="mono"></label>
      <label class="field">Banca <span class="hint">(facoltativo)</span><input name="bank_name" value="<?= e($s['shop_bank_name'] ?? '') ?>" maxlength="120"></label>
    </div>
    <label class="field">Istruzioni aggiuntive <span class="hint">(facoltative, mostrate nella pagina dell’ordine)</span>
      <textarea name="bank_note" rows="2" maxlength="500"><?= e($s['shop_bank_note'] ?? '') ?></textarea></label>
  </fieldset>

  <fieldset class="repeat">
    <legend>Stripe (carte, wallet) <?= $state('stripe') ?></legend>
    <label class="check"><input type="checkbox" name="pay_stripe" value="1"<?= $on('stripe') ?>> Accetta pagamenti con Stripe Checkout</label>
    <p class="hint">Il cliente paga sulla pagina sicura di Stripe. La chiave segreta è la stessa delle donazioni (stesso account e modalità).
      Nella dashboard Stripe crea un endpoint webhook verso <code><?= e(url('/negozio/webhook/stripe')) ?></code> con gli eventi
      <code><?= e(implode(', ', Payments::STRIPE_EVENTS)) ?></code> e incolla qui il suo segreto.</p>
    <div class="grid">
      <label class="field">Modalità
        <select name="stripe_mode"><option value="test"<?= $smode === 'test' ? ' selected' : '' ?>>Test</option><option value="live"<?= $smode === 'live' ? ' selected' : '' ?>>Live</option></select></label>
      <label class="field">Chiave segreta <span class="hint"><?= e(Stripe::masked('sk', $smode) ?: 'non impostata') ?></span>
        <input name="stripe_sk" type="password" class="mono" placeholder="sk_<?= e($smode) ?>_…"></label>
      <label class="field">Segreto del webhook del negozio <span class="hint"><?= e(Stripe::masked('shopwhsec', $smode) ?: 'non impostato') ?></span>
        <input name="stripe_whsec" type="password" class="mono" placeholder="whsec_…"></label>
    </div>
  </fieldset>

  <fieldset class="repeat">
    <legend>PayPal <?= $state('paypal') ?></legend>
    <label class="check"><input type="checkbox" name="pay_paypal" value="1"<?= $on('paypal') ?>> Accetta pagamenti PayPal</label>
    <p class="hint">Crea un’app REST su developer.paypal.com e un webhook verso <code><?= e(url('/negozio/webhook/paypal')) ?></code> con gli eventi
      <code><?= e(implode(', ', Payments::PAYPAL_EVENTS)) ?></code>; incolla qui Client ID, Secret e ID del webhook.</p>
    <div class="grid">
      <label class="field">Modalità
        <select name="paypal_mode"><option value="sandbox"<?= $pmode === 'sandbox' ? ' selected' : '' ?>>Sandbox</option><option value="live"<?= $pmode === 'live' ? ' selected' : '' ?>>Live</option></select></label>
      <label class="field">Client ID <input name="paypal_client" value="<?= e($s["paypal_client_$pmode"] ?? '') ?>" class="mono" maxlength="128"></label>
      <label class="field">Secret <span class="hint"><?= Payments::paypalSecret($pmode) !== '' ? 'salvato' : 'non impostato' ?></span>
        <input name="paypal_secret" type="password" class="mono" maxlength="128"></label>
      <label class="field">ID del webhook <input name="paypal_webhook" value="<?= e($s["paypal_webhook_$pmode"] ?? '') ?>" class="mono" maxlength="40"></label>
    </div>
  </fieldset>
  <p><button class="btn btn-primary">Salva</button></p>
</form>
