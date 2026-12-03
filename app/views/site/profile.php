<?php /** @var array $page @var array $d */ use GF\Core\View; ?>
<?= View::partial('partials/page-hero', ['title' => 'Profilo', 'kicker' => 'Chi sono', 'intro' => $d['intro'] ?? null]) ?>

<section class="wrap section-tight">
  <dl class="facts reveal">
    <?php foreach ($d['facts'] ?? [] as $f): ?><div><dt class="mono"><?= e($f['label']) ?></dt><dd><?= e($f['value']) ?></dd></div><?php endforeach ?>
  </dl>
</section>

<section class="section wrap" aria-labelledby="p-edu">
  <?= View::partial('partials/section-head', ['num' => '01', 'title' => 'Formazione', 'id' => 'p-edu']) ?>
  <ol class="timeline wide reveal">
    <?php foreach ($d['education'] ?? [] as $ed): ?>
    <li><span class="mono"><?= e($ed['period']) ?></span><strong><?= e($ed['title']) ?></strong><span class="muted"><?= e($ed['school']) ?><?= $ed['detail'] ? ' · ' . e($ed['detail']) : '' ?></span></li>
    <?php endforeach ?>
  </ol>
  <div class="two-col">
    <div class="reveal">
      <h3 class="h-small">Corsi di formazione</h3>
      <ul class="list-lines"><?php foreach ($d['courses'] ?? [] as $c): ?><li><span class="mono"><?= e($c['year']) ?></span><?= e($c['title']) ?></li><?php endforeach ?></ul>
    </div>
    <div class="reveal">
      <h3 class="h-small">Premi</h3>
      <ul class="list-lines"><?php foreach ($d['awards'] ?? [] as $c): ?><li><span class="mono"><?= e($c['year']) ?></span><?= e($c['title']) ?></li><?php endforeach ?></ul>
    </div>
  </div>
</section>

<section class="section wrap" aria-labelledby="p-skills">
  <?= View::partial('partials/section-head', ['num' => '02', 'title' => 'Competenze', 'id' => 'p-skills']) ?>
  <ul class="skill-grid">
    <?php foreach ($d['skills'] ?? [] as $i => $s): ?><li class="skill reveal"><span class="mono"><?= sprintf('%02d', $i + 1) ?></span><?= e($s) ?></li><?php endforeach ?>
  </ul>
</section>

<section class="section wrap" aria-labelledby="p-tech">
  <?= View::partial('partials/section-head', ['num' => '03', 'title' => 'Tecnologie', 'id' => 'p-tech']) ?>
  <div class="tech-grid">
    <?php foreach ($d['tech'] ?? [] as $g): ?>
    <div class="tech reveal">
      <p class="mono"><?= e($g['group']) ?></p>
      <ul class="chips"><?php foreach ($g['items'] as $it): ?><li><?= e($it) ?></li><?php endforeach ?></ul>
    </div>
    <?php endforeach ?>
  </div>
</section>

<section class="section wrap" aria-labelledby="p-sw">
  <?= View::partial('partials/section-head', ['num' => '04', 'title' => 'Software e piattaforme', 'id' => 'p-sw']) ?>
  <dl class="spec-table">
    <?php foreach ($d['software'] ?? [] as $s): ?><div class="reveal"><dt class="mono"><?= e($s['label']) ?></dt><dd><?= e($s['value']) ?></dd></div><?php endforeach ?>
  </dl>
</section>

<section class="band">
  <div class="wrap band-inner">
    <div><p class="mono">Prossimo passo</p><h2>Scarica il curriculum completo</h2></div>
    <a class="btn btn-dark" href="/cv/">Vai al CV <span aria-hidden="true">→</span></a>
  </div>
</section>
