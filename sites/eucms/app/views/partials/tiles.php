<?php
/** Griglia di serie o artisti (copertina quadrata, rotonda per gli artisti). @var array $rows @var string $base @var array $unit [singolare, plurale] */
?>
<ul class="tiles<?= $base === 'artisti' ? ' is-round' : '' ?>">
  <?php foreach ($rows as $r): ?>
  <li class="tile">
    <a href="/<?= e($base) ?>/<?= e($r['slug']) ?>/">
      <?php if (!empty($r['cover_path'])): ?><img src="/media/<?= e($r['cover_path']) ?>" alt="" loading="lazy" width="300" height="300">
      <?php else: ?><span class="tile-gen cover-gen v<?= cover_variant($r['slug']) ?>" aria-hidden="true"><span><?= e(initials($r['name'])) ?></span></span><?php endif ?>
      <strong><?= e($r['name']) ?></strong>
      <span class="muted small"><?= (int) $r['n'] ?> <?= e($unit[(int) $r['n'] === 1 ? 0 : 1]) ?></span>
    </a>
  </li>
  <?php endforeach ?>
</ul>
