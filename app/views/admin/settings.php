<?php
use GF\Core\Csrf;
/** @var array $values @var array $fields @var string $socialsForm @var array $legal */
$long = ['default_description', 'footer_notice', 'email_note'];
?>
<form method="post" action="/admin/impostazioni" class="panel">
  <?= Csrf::field() ?>
  <div class="grid">
    <?php foreach ($fields as $k => $label): $v = (string) ($values[$k] ?? ''); ?>
      <?php if (in_array($k, $long, true)): ?>
      <label class="field full"><?= e($label) ?> <textarea name="<?= e($k) ?>" rows="2"<?= $k === 'default_description' ? ' data-count="160"' : '' ?>><?= e($v) ?></textarea></label>
      <?php else: ?>
      <label class="field"><?= e($label) ?> <input name="<?= e($k) ?>" value="<?= e($v) ?>"<?= str_contains($k, 'email') && !str_contains($k, 'note') ? ' type="email"' : '' ?>></label>
      <?php endif ?>
    <?php endforeach ?>
    <?= $socialsForm ?>
  </div>
  <?php if ($legal): ?>
  <fieldset class="repeat"><legend>Privacy e cookie policy</legend>
    <p class="hint">Le pagine Privacy Policy e Cookie Policy si scrivono da sole con questi dati e i moduli attivi, e dichiarano che il sito non fa profilazione. La privacy resta in bozza finché non indichi titolare ed email (se vuota, si usa l’email pubblica).</p>
    <div class="grid">
    <?php foreach ($legal as $k => $label): ?>
      <label class="field"><?= e($label) ?> <input name="<?= e($k) ?>" value="<?= e((string) ($values[$k] ?? '')) ?>"<?= $k === 'legal_email' ? ' type="email"' : '' ?>></label>
    <?php endforeach ?>
    </div>
    <label class="check"><input type="checkbox" name="legal_auto" value="1"<?= ($values['legal_auto'] ?? '1') === '1' ? ' checked' : '' ?>> Genera automaticamente (togli la spunta se vuoi scriverle a mano in Pagine)</label>
  </fieldset>
  <?php endif ?>
  <button class="btn btn-primary">Salva impostazioni</button>
</form>
