<?php
/** Modulo supporters: elenco pubblico per categoria. @var array $supporters @var array $donors */
$groups = [];
foreach ($supporters as $s) {
    $groups[$s['category'] ?? 'Altri sostenitori'][] = $s;
}
?>
<header class="page-hero wrap">
  <p class="mono eyebrow rise"><span class="dot" aria-hidden="true"></span>Pubblicità responsabile</p>
  <h1 class="page-title rise">Sostenitori<span class="accent" aria-hidden="true">.</span></h1>
  <p class="lead rise">Realtà e persone che sostengono il progetto. Nessun banner, nessun tracciamento.</p>
</header>
<div class="wrap section-tight">
  <?php if (!$supporters && !$donors): ?><p class="muted">Ancora nessun sostenitore.</p><?php endif ?>
  <?php foreach ($groups as $cat => $list): ?>
  <section class="supporters-group" aria-label="<?= e((string) $cat) ?>">
    <h2><?= e((string) $cat) ?></h2>
    <ul class="supporters-grid">
      <?php foreach ($list as $s): ?>
      <li><a href="/sostenitori/<?= e($s['slug']) ?>/" class="supporter-card">
        <?php if ($s['logo_path']): ?><img src="/media/<?= e($s['logo_path']) ?>" alt="" loading="lazy"><?php endif ?>
        <strong><?= e($s['name']) ?></strong></a></li>
      <?php endforeach ?>
    </ul>
  </section>
  <?php endforeach ?>
  <?php if ($donors): ?>
  <section class="supporters-group" aria-labelledby="donors-title">
    <h2 id="donors-title">Grazie anche a</h2>
    <p class="supporters-donors"><?= e(implode(' · ', $donors)) ?></p>
  </section>
  <?php endif ?>
</div>
