<?php /** @var array $page @var array $d */ use GF\Core\View; ?>
<?= View::partial('partials/page-hero', ['title' => 'Curriculum', 'kicker' => 'Documenti', 'intro' => $d['intro'] ?? null]) ?>
<section class="wrap section-tight">
  <ul class="doc-list">
    <?php foreach ($d['documents'] ?? [] as $i => $doc):
      $available = is_file(PUBLIC_PATH . '/media/' . $doc['file']); ?>
    <li class="doc reveal">
      <span class="mono doc-num"><?= sprintf('%02d', $i + 1) ?></span>
      <div>
        <h2 class="doc-title"><?= e($doc['title']) ?></h2>
        <p class="muted"><?= e($doc['description']) ?></p>
      </div>
      <?php if ($available): ?>
        <a class="btn btn-primary" href="/media/<?= e($doc['file']) ?>" download>PDF <span aria-hidden="true">↓</span><span class="sr-only"> — <?= e($doc['title']) ?></span></a>
      <?php else: ?>
        <span class="mono muted">In arrivo</span>
      <?php endif ?>
    </li>
    <?php endforeach ?>
  </ul>
</section>
