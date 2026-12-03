<?php use GF\Core\Csrf; /** @var array $site @var array $zones @var array $editions */ ?>
<form method="post" class="form grid2">
  <?= Csrf::field() ?>
  <?php if ($editions): ?>
  <fieldset class="full editions">
    <legend>Configurazione del sito</legend>
    <p class="muted">Imposta moduli, pagine e menu iniziali. Potrai attivare o disattivare i moduli compatibili dal pannello, in Moduli.</p>
    <div class="edition-grid">
      <?php foreach ($editions as $key => $ed): ?>
      <label class="edition-card">
        <input type="radio" name="edition" value="<?= e($key) ?>" required<?= ($site['edition'] ?? '') === $key ? ' checked' : '' ?>>
        <strong><?= e($ed['label']) ?></strong>
        <span><?= e($ed['text']) ?></span>
      </label>
      <?php endforeach ?>
    </div>
  </fieldset>
  <?php endif ?>
  <label class="full">Indirizzo del sito <input name="url" type="url" value="<?= e($site['url']) ?>" required><small class="muted">Es. https://<?= e(SITE['domain']) ?> — usato per canonical, sitemap e feed.</small></label>
  <label>Titolo del sito <input name="name" value="<?= e($site['name']) ?>" required></label>
  <label>Email amministrativa <input name="email" type="email" value="<?= e($site['email']) ?>" required></label>
  <label>Lingua <select disabled><option>Italiano</option></select></label>
  <label>Fuso orario
    <select name="timezone"><?php foreach ($zones as $z): ?><option<?= $z === $site['timezone'] ? ' selected' : '' ?>><?= e($z) ?></option><?php endforeach ?></select>
  </label>
  <div class="full form-actions"><button class="btn btn-primary">Salva e prosegui <span aria-hidden="true">→</span></button></div>
</form>
