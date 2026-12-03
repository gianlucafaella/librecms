<?php
/** Configurazione Negozio. @var array $d @var array $site */
use GF\Core\View;
use GF\Modules\Shop;
$featured = module('shop') ? Shop::catalog(['per' => 8])['rows'] : [];
$latest = module('shop') ? Shop::catalog(['per' => 4, 'sort' => 'new'])['rows'] : [];
$cats = module('shop') ? array_filter(Shop::categories(), fn ($c) => $c['parent_id'] === null && $c['products'] > 0) : [];
?>
<section class="eu-hero wrap">
  <h1 class="eu-hero-title"><?= e($site['site_name'] ?? '') ?><span class="accent" aria-hidden="true">.</span></h1>
  <?php if (!empty($site['tagline'])): ?><p class="eu-hero-tag"><?= e($site['tagline']) ?></p><?php endif ?>
  <?php if (!empty($d['intro'])): ?><div class="lead prose"><?= $d['intro'] ?></div><?php endif ?>
</section>
<section class="section-tight wrap" aria-labelledby="s-shop">
  <?= View::partial('partials/section-head', ['num' => '01', 'title' => 'In evidenza', 'id' => 's-shop', 'link' => '/negozio/', 'linkLabel' => 'Tutti i prodotti']) ?>
  <?php if ($featured): ?><div class="p-grid"><?php foreach ($featured as $p) echo Shop::card($p) ?></div>
  <?php else: ?><p class="muted">Nessun prodotto pubblicato per ora.</p><?php endif ?>
</section>
<?php if ($cats): ?>
<section class="section-tight wrap" aria-labelledby="s-cats">
  <?= View::partial('partials/section-head', ['num' => '02', 'title' => 'Categorie', 'id' => 's-cats', 'link' => null, 'linkLabel' => null]) ?>
  <ul class="chips"><?php foreach ($cats as $c): ?><li><a href="/negozio/categoria/<?= e($c['slug']) ?>/"><?= e($c['name']) ?> <span class="muted">(<?= (int) $c['products'] ?>)</span></a></li><?php endforeach ?></ul>
</section>
<?php endif ?>
<?php if (count($latest) > 1): ?>
<section class="section-tight wrap" aria-labelledby="s-new">
  <?= View::partial('partials/section-head', ['num' => '03', 'title' => 'Novità', 'id' => 's-new', 'link' => '/negozio/?ordina=new', 'linkLabel' => 'Tutte le novità']) ?>
  <div class="p-grid"><?php foreach ($latest as $p) echo Shop::card($p) ?></div>
</section>
<?php endif ?>
