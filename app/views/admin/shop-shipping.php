<?php
use GF\Core\Csrf;
use GF\Modules\Cart;
use GF\Modules\Shop;
/** @var array $zones zone con le tariffe */
$types = fn (string $sel) => implode('', array_map(fn ($k, $v) => '<option value="' . e($k) . '"' . ($k === $sel ? ' selected' : '') . '>' . e($v) . '</option>', array_keys(Cart::RATE_TYPES), Cart::RATE_TYPES));
?>
<p class="actions"><a href="/admin/negozio">← Negozio</a> · <a href="/admin/coupon">Coupon</a></p>
<p class="hint">Una zona vale per i paesi elencati (codici ISO separati da virgole: <?= e(implode(', ', array_keys(Cart::COUNTRIES))) ?>); <code>*</code> = tutti gli altri paesi.
  Si usa la prima zona che contiene il paese del cliente. «Gratuita sopra una soglia» compare solo se il totale dei prodotti, dopo lo sconto, raggiunge la soglia.</p>
<?php foreach ($zones as $z): ?>
<form method="post" action="/admin/negozio/spedizioni" class="form">
  <?= Csrf::field() ?><input type="hidden" name="zone_id" value="<?= (int) $z['id'] ?>">
  <fieldset class="repeat">
    <legend><?= e($z['name']) ?></legend>
    <div class="grid">
      <label class="field">Nome <input name="name" value="<?= e($z['name']) ?>" required></label>
      <label class="field">Paesi <input name="countries" value="<?= e($z['countries']) ?>" class="mono" required></label>
      <label class="field">Ordine <input name="sort" type="number" value="<?= (int) $z['sort'] ?>"></label>
    </div>
    <table class="table table-compact">
      <thead><tr><th>Tipo</th><th>Nome mostrato</th><th>Costo</th><th>Soglia gratuità</th><th>Ordine</th><th>Elimina</th></tr></thead>
      <tbody>
      <?php foreach ($z['rates'] as $r): $k = (int) $r['id']; ?>
        <tr>
          <td><select name="rates[<?= $k ?>][type]" aria-label="Tipo"><?= $types($r['type']) ?></select></td>
          <td><input name="rates[<?= $k ?>][name]" value="<?= e($r['name']) ?>" aria-label="Nome"></td>
          <td><input name="rates[<?= $k ?>][cost]" value="<?= e(Shop::decimal((int) $r['cost'])) ?>" inputmode="decimal" aria-label="Costo"></td>
          <td><input name="rates[<?= $k ?>][min_total]" value="<?= e(Shop::decimal($r['min_total'] === null ? null : (int) $r['min_total'])) ?>" inputmode="decimal" aria-label="Soglia"></td>
          <td><input name="rates[<?= $k ?>][sort]" type="number" value="<?= (int) $r['sort'] ?>" aria-label="Ordine"></td>
          <td><input type="checkbox" name="rates[<?= $k ?>][delete]" value="1" aria-label="Elimina <?= e($r['name']) ?>"></td>
        </tr>
      <?php endforeach ?>
        <tr>
          <td><select name="new[type]" aria-label="Tipo della nuova tariffa"><?= $types('flat') ?></select></td>
          <td><input name="new[name]" placeholder="Nuova tariffa" aria-label="Nome della nuova tariffa"></td>
          <td><input name="new[cost]" inputmode="decimal" placeholder="0,00" aria-label="Costo"></td>
          <td><input name="new[min_total]" inputmode="decimal" aria-label="Soglia"></td>
          <td><input name="new[sort]" type="number" value="<?= count($z['rates']) ?>" aria-label="Ordine"></td>
          <td></td>
        </tr>
      </tbody>
    </table>
    <p><button class="btn btn-primary" name="action" value="zone_save">Salva la zona</button>
      <button class="btn btn-danger btn-small" name="action" value="zone_delete" formnovalidate>Elimina la zona</button></p>
  </fieldset>
</form>
<?php endforeach ?>
<form method="post" action="/admin/negozio/spedizioni" class="actions">
  <?= Csrf::field() ?><input type="hidden" name="action" value="zone_add">
  <label class="field">Nuova zona <input name="name" required placeholder="es. Europa"></label>
  <label class="field">Paesi <input name="countries" required placeholder="FR, DE, ES" class="mono"></label>
  <button class="btn btn-small">Crea zona</button>
</form>
