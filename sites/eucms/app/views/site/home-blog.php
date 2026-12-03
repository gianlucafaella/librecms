<?php
/** Configurazione Blog. @var array $d @var array $site */
use GF\Core\View;
use GF\Repositories\Content;
$posts = Content::entries('post', 9);
$episodes = module('podcast') ? Content::entries('podcast', 4) : [];
$cats = module('homesections') ? array_filter(\GF\Modules\Categories::all(), fn ($c) => !$c['depth'] && $c['n'] > 0) : [];
?>
<section class="eu-hero wrap">
  <h1 class="eu-hero-title"><?= e($site['site_name'] ?? '') ?><span class="accent" aria-hidden="true">.</span></h1>
  <?php if (!empty($site['tagline'])): ?><p class="eu-hero-tag"><?= e($site['tagline']) ?></p><?php endif ?>
  <?php if (!empty($d['intro'])): ?><div class="lead prose"><?= $d['intro'] ?></div><?php endif ?>
</section>
<section class="section-tight wrap" aria-labelledby="s-latest">
  <?= View::partial('partials/section-head', ['num' => '01', 'title' => 'Ultimi articoli', 'id' => 's-latest', 'link' => '/blog/', 'linkLabel' => 'Tutti gli articoli']) ?>
  <?php if ($posts): ?><div class="post-list"><?php foreach ($posts as $e) echo View::partial('partials/post-row', ['e' => $e]) ?></div>
  <?php else: ?><p class="muted">Nessun articolo pubblicato per ora.</p><?php endif ?>
</section>
<?php if ($cats): ?>
<section class="section-tight wrap" aria-labelledby="s-cats">
  <?= View::partial('partials/section-head', ['num' => '02', 'title' => 'Categorie', 'id' => 's-cats', 'link' => null, 'linkLabel' => null]) ?>
  <ul class="chips"><?php foreach ($cats as $c): ?><li><a href="/category/<?= e($c['slug']) ?>/"><?= e($c['name']) ?> <span class="muted">(<?= (int) $c['n'] ?>)</span></a></li><?php endforeach ?></ul>
</section>
<?php endif ?>
<?php if ($episodes): ?>
<section class="section-tight wrap" aria-labelledby="s-pod">
  <?= View::partial('partials/section-head', ['num' => '03', 'title' => 'Podcast', 'id' => 's-pod', 'link' => '/podcast/', 'linkLabel' => 'Tutti gli episodi']) ?>
  <?= View::partial('partials/tracks', ['entries' => $episodes, 'tracks' => \GF\Modules\Audio::tracks($episodes)]) ?>
</section>
<?php endif ?>
