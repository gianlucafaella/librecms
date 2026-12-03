<?php
/** @var array $page @var array $d @var string $type @var array $entries @var array $pagination */
use GF\Core\View;
$kicker = ['post' => 'Articoli e approfondimenti', 'portfolio' => 'Lavori selezionati', 'project' => 'Sperimentazioni e side project'][$type];
?>
<?= View::partial('partials/page-hero', ['title' => $page['title'], 'kicker' => $kicker, 'intro' => $d['intro'] ?? null]) ?>
<section class="wrap section-tight">
  <?php if (!$entries): ?>
    <p class="muted">Nessun contenuto pubblicato per ora.</p>
  <?php elseif ($type === 'post'): ?>
    <div class="post-list"><?php foreach ($entries as $e) echo View::partial('partials/post-row', ['e' => $e]) ?></div>
  <?php else: ?>
    <div class="card-grid<?= $type === 'project' ? ' two' : '' ?>"><?php foreach ($entries as $e) echo View::partial('partials/card', ['e' => $e]) ?></div>
  <?php endif ?>

  <?php if ($pagination['pages'] > 1): ?>
  <nav class="pagination mono" aria-label="Paginazione">
    <?php for ($i = 1; $i <= $pagination['pages']; $i++): ?>
      <a href="<?= e($pagination['base'] . ($i > 1 ? '?pagina=' . $i : '')) ?>"<?= $i === $pagination['current'] ? ' aria-current="page"' : '' ?>><?= sprintf('%02d', $i) ?></a>
    <?php endfor ?>
  </nav>
  <?php endif ?>
</section>
