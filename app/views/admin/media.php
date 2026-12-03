<?php
use GF\Core\Auth;
use GF\Core\Csrf;
/** @var array $rows @var string $q @var string $maxUpload */
?>
<section class="panel">
  <form method="post" action="/admin/media" enctype="multipart/form-data" class="upload">
    <?= Csrf::field() ?>
    <label class="drop">
      <input type="file" name="files[]" multiple required accept="image/jpeg,image/png,image/webp,image/gif,image/avif,application/pdf<?= module('embeds') || module('podcast') ? ',video/mp4,video/webm,audio/mpeg,audio/mp4,audio/x-m4a,audio/ogg' : '' ?>">
      <span>Scegli o trascina qui immagini e PDF</span>
      <span class="hint">Max 10 MB per file (limite server: <?= e($maxUpload) ?>). Le immagini vengono convertite in WebP, ridimensionate a 2000 px e ripulite dai metadati EXIF.</span>
    </label>
    <button class="btn btn-primary">Carica</button>
  </form>
</section>

<div class="toolbar">
  <form method="get" class="search" role="search">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cerca file o testo alternativo" aria-label="Cerca">
    <button class="btn btn-small">Cerca</button>
  </form>
  <?php if (Auth::isAdmin()): ?>
  <form method="post" action="/admin/media" data-confirm="Convertire in WebP tutte le immagini JPG/PNG esistenti e aggiornare i riferimenti nei contenuti?">
    <?= Csrf::field() ?><input type="hidden" name="action" value="optimize">
    <button class="btn btn-small">Ottimizza esistenti (WebP)</button>
  </form>
  <?php endif ?>
</div>

<?php if (!$rows): ?><p class="muted">Nessun file.</p><?php endif ?>
<ul class="media-grid">
  <?php foreach ($rows as $m): $isImg = str_starts_with($m['mime'], 'image/'); $src = '/media/' . $m['path']; ?>
  <li class="media-item" id="m<?= (int) $m['id'] ?>">
    <a href="<?= e($src) ?>" target="_blank" rel="noopener" class="media-thumb">
      <?php if ($isImg): ?><img src="<?= e($src) ?>" alt="" loading="lazy"><?php else: ?><span class="mono"><?= e(strtoupper(pathinfo($m['path'], PATHINFO_EXTENSION))) ?></span><?php endif ?>
    </a>
    <p class="mono small media-path" title="<?= e($m['path']) ?>"><?= e(basename($m['path'])) ?></p>
    <p class="small muted"><?= $m['width'] ? (int) $m['width'] . '×' . (int) $m['height'] . ' · ' : '' ?><?= round($m['size'] / 1024) ?> KB</p>
    <p><button type="button" class="linkish small" data-copy="<?= e($src) ?>">Copia URL</button></p>
    <form method="post" action="/admin/media/<?= (int) $m['id'] ?>" class="media-meta">
      <?= Csrf::field() ?>
      <label class="field small">Testo alternativo <input name="alt" value="<?= e($m['alt']) ?>"<?= $isImg && $m['alt'] === '' ? ' class="missing"' : '' ?>></label>
      <label class="field small">Titolo <input name="title" value="<?= e($m['title']) ?>"></label>
      <button class="btn btn-small">Salva</button>
    </form>
    <form method="post" action="/admin/media/<?= (int) $m['id'] ?>/elimina" data-confirm="Eliminare definitivamente questo file?">
      <?= Csrf::field() ?><button class="linkish small danger">Elimina</button>
    </form>
  </li>
  <?php endforeach ?>
</ul>
