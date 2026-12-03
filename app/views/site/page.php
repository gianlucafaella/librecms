<?php /** @var array $page @var array $d @var ?string $builderHtml */ use GF\Core\View; ?>
<?php if (isset($builderHtml)): ?>
<h1 class="sr-only"><?= e($page['title']) ?></h1>
<div class="builder-page"><?= $builderHtml ?></div>
<?php else: ?>
<?= View::partial('partials/page-hero', ['title' => $page['title'], 'intro' => $d['intro'] ?? null]) ?>
<div class="wrap">
  <div class="prose article-body"><?= $page['body'] ?? '' ?></div>
  <?php if (module('collaborations') && ($page['slug'] ?? '') === 'collabora'): ?><?= View::partial('partials/collab-form', ['form' => $form ?? []]) ?><?php endif ?>
  <?php if (module('stripe') && ($page['slug'] ?? '') === 'sostienici'): ?><?= View::partial('partials/donate') ?><?php endif ?>
</div>
<?php endif ?>
