<?php
/** Card di un lavoro/progetto. @var array $e */
use GF\Repositories\Content;
[$client, $role] = split_title($e['title']);
$href = Content::entryUrl($e);
?>
<article class="card reveal">
  <a class="card-link" href="<?= e($href) ?>">
    <div class="card-media">
      <?php if (!empty($e['cover_path']) && is_file(PUBLIC_PATH . '/media/' . $e['cover_path'])): ?>
        <img src="/media/<?= e($e['cover_path']) ?>" alt="<?= e($e['cover_alt'] ?: $e['title']) ?>" loading="lazy" decoding="async"<?= $e['cover_w'] ? ' width="' . (int) $e['cover_w'] . '" height="' . (int) $e['cover_h'] . '"' : '' ?>>
      <?php else: ?>
        <div class="cover-gen v<?= cover_variant($e['slug']) ?>" aria-hidden="true"><span><?= e(initials($client)) ?></span></div>
      <?php endif ?>
    </div>
    <div class="card-body">
      <?php if ($role): ?><p class="mono card-kicker"><?= e($role) ?></p><?php endif ?>
      <h3 class="card-title"><?= e($client) ?></h3>
      <?php if (!empty($e['excerpt'])): ?><p class="card-text"><?= e(excerpt($e['excerpt'], 120)) ?></p><?php endif ?>
      <span class="card-arrow" aria-hidden="true">→</span>
    </div>
  </a>
</article>
