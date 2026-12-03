<?php
/**
 * LibreCMS: archivio di qualsiasi tipo (articoli, lavori, progetti, episodi, brani).
 * @var array $page @var array $d @var string $type @var array $entries @var array $pagination
 */
use GF\Core\View;
use GF\Modules\Audio;
$kicker = ['post' => 'Articoli e approfondimenti', 'portfolio' => 'Lavori selezionati', 'project' => 'Progetti', 'podcast' => 'Podcast', 'song' => 'Musica'][$type] ?? '';
$audio = in_array($type, ['podcast', 'song'], true);
$series = $type === 'podcast' && module('podcast') && $pagination['current'] === 1 ? Audio::all('series') : [];
?>
<?= View::partial('partials/page-hero', ['title' => $page['title'], 'kicker' => $kicker, 'intro' => $d['intro'] ?? null]) ?>
<?php if ($series): ?>
<section class="wrap section-tight" aria-labelledby="s-series">
  <h2 id="s-series" class="eu-h2">Serie</h2>
  <?= View::partial('partials/tiles', ['rows' => $series, 'base' => 'serie', 'unit' => ['episodio', 'episodi']]) ?>
</section>
<?php endif ?>
<section class="wrap section-tight"<?= $series ? ' aria-labelledby="s-all"' : '' ?>>
  <?php if ($series): ?><h2 id="s-all" class="eu-h2">Tutti gli episodi</h2><?php endif ?>
  <?php if (!$entries): ?>
    <p class="muted">Nessun contenuto pubblicato per ora.</p>
  <?php elseif ($audio): ?>
    <?= View::partial('partials/tracks', ['entries' => $entries, 'tracks' => Audio::tracks($entries)]) ?>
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
