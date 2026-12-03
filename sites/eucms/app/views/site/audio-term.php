<?php
/** Serie (episodi) o artista (brani). @var array $term @var string $tax @var array $t @var array $entries @var array $tracks */
use GF\Core\View;
?>
<header class="audio-head wrap">
  <div class="audio-cover<?= $tax === 'artist' ? ' is-round' : '' ?>">
    <?php if ($term['cover_path']): ?><img src="/media/<?= e($term['cover_path']) ?>" alt="" width="320" height="320" fetchpriority="high">
    <?php else: ?><span class="cover-gen v<?= cover_variant($term['slug']) ?>" aria-hidden="true"><span><?= e(initials($term['name'])) ?></span></span><?php endif ?>
  </div>
  <div class="audio-info">
    <p class="mono eyebrow"><span class="dot" aria-hidden="true"></span><?= $tax === 'series' ? 'Podcast' : 'Artista' ?></p>
    <h1 class="audio-title"><?= e($term['name']) ?></h1>
    <p class="mono muted"><?= count($entries) ?> <?= $tax === 'series' ? (count($entries) === 1 ? 'episodio' : 'episodi') : (count($entries) === 1 ? 'brano' : 'brani') ?></p>
    <?php if ($term['description']): ?><div class="prose"><?= nl2br(e($term['description'])) ?></div><?php endif ?>
    <?php if ($tax === 'series' && module('podcast')): ?><p class="small"><a href="/podcast/feed.xml">Feed RSS del podcast ↗</a></p><?php endif ?>
  </div>
</header>
<section class="wrap section-tight">
  <?php if ($entries): ?><?= View::partial('partials/tracks', ['entries' => $entries, 'tracks' => $tracks]) ?>
  <?php else: ?><p class="muted">Nessun contenuto pubblicato per ora.</p><?php endif ?>
</section>
