<?php
use GF\Core\Csrf;
use GF\Modules\Cart;
use GF\Modules\Shop;
/** @var array $c */
$day = fn (?string $dt) => $dt ? substr($dt, 0, 10) : '';
?>
<p class="actions"><a href="/admin/coupon">← Coupon</a></p>
<form method="post" action="/admin/coupon/<?= (int) $c['id'] ?>" class="form">
  <?= Csrf::field() ?>
  <div class="grid">
    <label class="field">Codice <input name="code" value="<?= e($c['code']) ?>" required pattern="[A-Za-z0-9_\-]{2,50}" class="mono"></label>
    <label class="field">Tipo
      <select name="type"><?php foreach (Cart::COUPON_TYPES as $k => $v): ?><option value="<?= e($k) ?>"<?= $c['type'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach ?></select></label>
    <label class="field">Valore <span class="hint">percentuale (1–100) o importo (es. 5,00); ignorato per la spedizione gratuita</span>
      <input name="amount" value="<?= e($c['type'] === 'fixed' ? Shop::decimal((int) $c['amount']) : (string) (int) $c['amount']) ?>" inputmode="decimal"></label>
    <label class="field">Ordine minimo <span class="hint">(facoltativo)</span><input name="min_total" value="<?= e(Shop::decimal($c['min_total'] === null ? null : (int) $c['min_total'])) ?>" inputmode="decimal"></label>
    <label class="field">Valido dal <input type="date" name="starts_at" value="<?= e($day($c['starts_at'])) ?>"></label>
    <label class="field">Valido fino al <input type="date" name="expires_at" value="<?= e($day($c['expires_at'])) ?>"></label>
    <label class="field">Utilizzi totali <span class="hint">(vuoto = illimitati)</span><input name="usage_limit" type="number" min="1" value="<?= e((string) ($c['usage_limit'] ?? '')) ?>"></label>
    <label class="field">Utilizzi per cliente (email) <input name="per_email_limit" type="number" min="1" value="<?= e((string) ($c['per_email_limit'] ?? '')) ?>"></label>
  </div>
  <label class="check"><input type="checkbox" name="active" value="1"<?= $c['active'] ? ' checked' : '' ?>> Attivo</label>
  <p><button class="btn btn-primary">Salva</button></p>
</form>
<form method="post" action="/admin/coupon/<?= (int) $c['id'] ?>" data-confirm="Eliminare il coupon <?= e($c['code']) ?>?">
  <?= Csrf::field() ?><input type="hidden" name="action" value="delete"><button class="btn btn-danger btn-small">Elimina coupon</button>
</form>
