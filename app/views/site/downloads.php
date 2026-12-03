<?php /** @var array $page @var array $d */ use GF\Core\View; ?>
<?= View::partial('partials/page-hero', ['title' => 'Download', 'kicker' => 'Strumenti consigliati', 'intro' => $d['intro'] ?? null]) ?>
<?php foreach ($d['groups'] ?? [] as $gi => $g): ?>
<section class="section-tight wrap" aria-labelledby="dl-<?= $gi ?>">
  <?= View::partial('partials/section-head', ['num' => sprintf('%02d', $gi + 1), 'title' => $g['name'], 'id' => 'dl-' . $gi]) ?>
  <ul class="tool-grid">
    <?php foreach ($g['items'] as $it): ?>
    <li class="tool reveal">
      <a href="<?= e(safe_url($it['url'])) ?>" rel="noopener" target="_blank">
        <span class="mono tool-license"><?= e($it['license']) ?></span>
        <strong><?= e($it['title']) ?></strong>
        <span class="muted"><?= e($it['text']) ?></span>
        <span class="tool-go mono">Sito ufficiale ↗</span>
      </a>
    </li>
    <?php endforeach ?>
  </ul>
</section>
<?php endforeach ?>
