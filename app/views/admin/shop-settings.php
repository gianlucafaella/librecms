<?php
use GF\Core\Csrf;
use GF\Modules\Cart;
use GF\Modules\Shop;
/** @var array $s impostazioni del sito @var array $taxes aliquote IVA (country, class, rate) */
$classSel = fn (string $sel) => implode('', array_map(fn ($k, $v) => '<option value="' . e($k) . '"' . ($k === $sel ? ' selected' : '') . '>' . e($v) . '</option>', array_keys(Shop::TAX_CLASSES), Shop::TAX_CLASSES));
?>
<p class="actions"><a href="/admin/prodotti">Prodotti</a> · <a href="/admin/negozio/spedizioni">Spedizioni</a> · <a href="/admin/negozio/pagamenti">Pagamenti</a> · <a href="/admin/negozio/email">Email degli ordini</a> · <a href="/admin/coupon">Coupon</a></p>
<form method="post" action="/admin/negozio" class="form">
  <?= Csrf::field() ?>
  <fieldset class="repeat">
    <legend>Catalogo</legend>
    <div class="grid">
      <label class="field">Vista predefinita <span class="hint">(il visitatore può cambiarla)</span>
        <select name="shop_view"><?php foreach (Shop::VIEWS as $k => $v): ?><option value="<?= e($k) ?>"<?= ($s['shop_view'] ?? 'grid') === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach ?></select></label>
      <label class="field">Prodotti per pagina <input name="shop_per_page" type="number" min="4" max="60" value="<?= (int) ($s['shop_per_page'] ?? 12) ?>"></label>
      <label class="field">Valuta (codice ISO) <input name="shop_currency" value="<?= e($s['shop_currency'] ?? 'EUR') ?>" maxlength="3" class="mono" pattern="[A-Za-z]{3}"></label>
    </div>
    <label class="check"><input type="checkbox" name="shop_hide_out" value="1"<?= !empty($s['shop_hide_out']) ? ' checked' : '' ?>> Nascondi i prodotti esauriti</label>
  </fieldset>
  <fieldset class="repeat">
    <legend>Prezzi e IVA</legend>
    <label class="check"><input type="checkbox" name="shop_prices_include_tax" value="1"<?= ($s['shop_prices_include_tax'] ?? '1') !== '0' ? ' checked' : '' ?>> I prezzi inseriti sono IVA inclusa</label>
    <label class="field">Paese del negozio <span class="hint">(aliquote e spedizioni quando il paese del cliente non è ancora noto)</span>
      <select name="shop_country"><?php foreach (Cart::COUNTRIES as $k => $v): ?><option value="<?= e($k) ?>"<?= ($s['shop_country'] ?? 'IT') === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach ?></select></label>
    <p class="hint">Aliquote per paese e classe. Paese <code>*</code> = tutti i paesi senza un’aliquota propria (per l’OSS aggiungi le aliquote dei paesi UE in cui vendi). Svuota la percentuale per eliminare una riga.</p>
    <table class="table table-compact">
      <thead><tr><th>Paese</th><th>Classe</th><th>Aliquota %</th></tr></thead>
      <tbody>
      <?php foreach ([...$taxes, ['country' => '', 'class' => 'standard', 'rate' => null]] as $i => $r): ?>
        <tr>
          <td><input name="tax[<?= $i ?>][country]" value="<?= e($r['country']) ?>" maxlength="2" class="mono" placeholder="DE" aria-label="Paese"></td>
          <td><select name="tax[<?= $i ?>][class]" aria-label="Classe"><?= $classSel($r['class']) ?></select></td>
          <td><input name="tax[<?= $i ?>][rate]" value="<?= $r['rate'] === null ? '' : e(rtrim(rtrim(number_format((int) $r['rate'] / 100, 2, ',', ''), '0'), ',')) ?>" inputmode="decimal" aria-label="Aliquota"></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </fieldset>
  <fieldset class="repeat">
    <legend>Ordini</legend>
    <label class="field">Email per i nuovi ordini <span class="hint">(vuoto = mittente delle email del sito)</span>
      <input name="shop_notify_email" type="email" value="<?= e($s['shop_notify_email'] ?? '') ?>" maxlength="190"></label>
  </fieldset>
  <p><button class="btn btn-primary">Salva</button></p>
</form>
