<?php
use GF\Core\Csrf;
/** @var string $name @var string $primary @var string $accent @var string $logo @var string $favicon @var bool $customLogo @var bool $customFavicon */
?>
<form method="post" action="/admin/aspetto" class="panel" enctype="multipart/form-data">
  <?= Csrf::field() ?>
  <label class="field">Nome del sito <input name="site_name" value="<?= e($name) ?>" required maxlength="120"></label>

  <div class="grid">
    <div class="field">
      <span>Logo attuale</span>
      <img class="brand-preview" src="<?= e($logo) ?>" alt="Logo attuale" width="220" height="64">
      <label class="field">Nuovo logo <span class="hint">PNG, JPEG o WebP; orizzontale, sfondo trasparente consigliato</span>
        <input type="file" name="logo" accept="image/png,image/jpeg,image/webp"></label>
      <?php if ($customLogo): ?><label class="check"><input type="checkbox" name="reset_logo" value="1"> Torna al logo LibreCMS</label><?php endif ?>
    </div>
    <div class="field">
      <span>Favicon attuale</span>
      <img class="favicon-preview" src="<?= e($favicon) ?>" alt="Favicon attuale" width="48" height="48">
      <label class="field">Nuova favicon <span class="hint">PNG o WebP quadrata, almeno 192 × 192 px</span>
        <input type="file" name="favicon" accept="image/png,image/webp"></label>
      <?php if ($customFavicon): ?><label class="check"><input type="checkbox" name="reset_favicon" value="1"> Torna alla favicon LibreCMS</label><?php endif ?>
    </div>
  </div>

  <div class="grid">
    <label class="field">Colore principale <input type="color" name="brand_primary" value="<?= e($primary) ?>"></label>
    <label class="field">Colore secondario <input type="color" name="brand_accent" value="<?= e($accent) ?>"></label>
  </div>
  <p class="hint">Per i testi e i pulsanti il sito usa automaticamente una variante più chiara o più scura dei colori scelti, così il contrasto resta leggibile (WCAG AA) sia con il tema chiaro sia con quello scuro.</p>
  <button class="btn btn-primary">Salva aspetto</button>
</form>
