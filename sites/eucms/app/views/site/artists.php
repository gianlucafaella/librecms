<?php
/** Tutti gli artisti. @var array $artists */
use GF\Core\View;
?>
<?= View::partial('partials/page-hero', ['title' => 'Artisti', 'kicker' => 'Musica', 'intro' => null]) ?>
<section class="wrap section-tight">
  <?php if ($artists): ?><?= View::partial('partials/tiles', ['rows' => $artists, 'base' => 'artisti', 'unit' => ['brano', 'brani']]) ?>
  <?php else: ?><p class="muted">Nessun artista per ora.</p><?php endif ?>
</section>
