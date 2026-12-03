<?php
/** Modulo supporters: pagina dedicata. @var array $s @var array $entries */
use GF\Core\View;
?>
<header class="page-hero wrap">
  <p class="mono eyebrow rise"><span class="dot" aria-hidden="true"></span><?= e($s['category'] ?: 'Sostenitore') ?></p>
  <h1 class="page-title rise"><?= e($s['name']) ?><span class="accent" aria-hidden="true">.</span></h1>
</header>
<div class="wrap supporter-page">
  <?php if ($s['logo_path']): ?><img class="supporter-logo" src="/media/<?= e($s['logo_path']) ?>" alt="<?= e($s['logo_alt'] ?: 'Logo di ' . $s['name']) ?>"><?php endif ?>
  <?php if ($s['description']): ?><div class="prose"><?= $s['description'] ?></div><?php endif ?>
  <?php if ($s['website']): ?><p><a class="btn-pdf supporter-link" href="<?= e($s['website']) ?>" rel="sponsored noopener" target="_blank">Visita il sito ↗</a></p><?php endif ?>
</div>
<?php if ($entries): ?>
<section class="wrap section-tight" aria-labelledby="supported-title">
  <h2 id="supported-title">Contenuti sostenuti</h2>
  <div class="post-list"><?php foreach ($entries as $e) echo View::partial('partials/post-row', ['e' => $e]) ?></div>
</section>
<?php endif ?>
<p class="wrap"><a href="/sostenitori/">← Tutti i sostenitori</a></p>
