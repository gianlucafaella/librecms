<?php
/** Configurazione Podcast: catalogo. @var array $d @var array $site @var array $series @var array $episodes @var array $songs @var array $artists */
use GF\Core\View;
use GF\Modules\Audio;
?>
<section class="eu-hero listen-hero wrap">
  <h1 class="eu-hero-title"><?= e($site['site_name'] ?? '') ?><span class="accent" aria-hidden="true">.</span></h1>
  <?php $intro = trim((string) ($d['intro'] ?? '')) ?>
  <?php if (str_starts_with($intro, '<')): ?><div class="eu-hero-tag"><?= $intro ?></div><?php else: ?><p class="eu-hero-tag"><?= e($intro !== '' ? $intro : ($site['tagline'] ?? '')) ?></p><?php endif ?>
  <form class="big-search" action="/cerca/" method="get" role="search">
    <label class="sr-only" for="home-q">Cerca nel catalogo</label>
    <input id="home-q" name="q" type="search" placeholder="Cerca podcast, episodi, brani, artisti" autocomplete="off">
    <button class="btn btn-primary">Cerca</button>
  </form>
</section>
<?php if ($series): ?>
<section class="section-tight wrap" aria-labelledby="s-series">
  <?= View::partial('partials/section-head', ['num' => '01', 'title' => 'Serie', 'id' => 's-series', 'link' => '/podcast/', 'linkLabel' => 'Tutti i podcast']) ?>
  <?= View::partial('partials/tiles', ['rows' => $series, 'base' => 'serie', 'unit' => ['episodio', 'episodi']]) ?>
</section>
<?php endif ?>
<?php if ($episodes): ?>
<section class="section-tight wrap" aria-labelledby="s-episodes">
  <?= View::partial('partials/section-head', ['num' => '02', 'title' => 'Nuovi episodi', 'id' => 's-episodes', 'link' => '/podcast/', 'linkLabel' => 'Archivio']) ?>
  <?= View::partial('partials/tracks', ['entries' => $episodes, 'tracks' => Audio::tracks($episodes)]) ?>
</section>
<?php endif ?>
<?php if ($songs): ?>
<section class="section-tight wrap" aria-labelledby="s-songs">
  <?= View::partial('partials/section-head', ['num' => '03', 'title' => 'Brani', 'id' => 's-songs', 'link' => '/brani/', 'linkLabel' => 'Tutti i brani']) ?>
  <?= View::partial('partials/tracks', ['entries' => $songs, 'tracks' => Audio::tracks($songs)]) ?>
</section>
<?php endif ?>
<?php if ($artists): ?>
<section class="section-tight wrap" aria-labelledby="s-artists">
  <?= View::partial('partials/section-head', ['num' => '04', 'title' => 'Artisti', 'id' => 's-artists', 'link' => '/artisti/', 'linkLabel' => 'Tutti gli artisti']) ?>
  <?= View::partial('partials/tiles', ['rows' => $artists, 'base' => 'artisti', 'unit' => ['brano', 'brani']]) ?>
</section>
<?php endif ?>
<?php if (!$series && !$episodes && !$songs && !$artists): ?>
<section class="section-tight wrap"><p class="muted">Il catalogo è ancora vuoto: aggiungi serie, episodi, artisti e brani dal pannello.</p></section>
<?php endif ?>
