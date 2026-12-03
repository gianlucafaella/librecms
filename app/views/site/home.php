<?php
/** @var array $d @var array $profile @var array $portfolio @var array $projects @var array $posts @var array $counts @var array $site */
use GF\Core\View;
$skills = $profile['skills'] ?? [];
$langs = 4;
$cv = json_data(\GF\Repositories\Content::page('cv')['data'] ?? null)['documents'][0] ?? null;
?>
<section class="hero" aria-labelledby="hero-title">
  <div class="hero-glow" aria-hidden="true"></div>
  <canvas class="hero-net" aria-hidden="true"></canvas>
  <div class="wrap">
    <p class="mono eyebrow rise"><span class="dot" aria-hidden="true"></span><?= e($d['eyebrow'] ?? '') ?></p>
    <h1 id="hero-title" class="hero-title">
      <span class="hero-name rise"><?= e($site['site_name'] ?? '') ?></span>
      <?php foreach ($d['headline'] ?? [] as $i => $line): ?>
        <span class="hero-line rise<?= $i === 1 ? ' is-outline' : '' ?>"><?= e($line) ?></span>
      <?php endforeach ?>
    </h1>
    <div class="hero-foot">
      <p class="lead rise"><?= e($d['lead'] ?? '') ?></p>
      <div class="hero-actions rise">
        <a class="btn btn-primary" href="/portfolio/">Guarda i lavori <span aria-hidden="true">→</span></a>
        <a class="btn btn-ghost" href="/cv/">Scarica il CV</a>
      </div>
    </div>
    <dl class="hero-stats rise">
      <div><dt class="mono">Lavori</dt><dd><?= (int) $counts['portfolio'] ?></dd></div>
      <div><dt class="mono">Progetti</dt><dd><?= (int) $counts['project'] ?></dd></div>
      <div><dt class="mono">Lingue</dt><dd><?= $langs ?></dd></div>
      <div><dt class="mono">Base</dt><dd class="small"><?= e($site['location'] ?? '') ?></dd></div>
    </dl>
  </div>
</section>
<script src="<?= e(asset('js/hero-net.js')) ?>" defer></script>

<?php if ($skills): ?>
<div class="marquee" aria-label="Competenze">
  <ul class="marquee-track">
    <?php foreach ($skills as $s): ?><li><?= e($s) ?></li><?php endforeach ?>
  </ul>
  <ul class="marquee-track" aria-hidden="true">
    <?php foreach ($skills as $s): ?><li><?= e($s) ?></li><?php endforeach ?>
  </ul>
</div>
<?php endif ?>

<section class="section wrap" aria-labelledby="s-about">
  <?= View::partial('partials/section-head', ['num' => '01', 'title' => $d['about_title'] ?? 'In breve', 'id' => 's-about', 'link' => '/profilo/', 'linkLabel' => 'Profilo completo']) ?>
  <div class="about-grid">
    <div class="prose big reveal"><?= $d['about'] ?? '' ?></div>
    <ol class="timeline reveal">
      <?php foreach ($profile['education'] ?? [] as $ed): ?>
      <li>
        <span class="mono"><?= e($ed['period']) ?></span>
        <strong><?= e($ed['title']) ?></strong>
        <span class="muted"><?= e($ed['school']) ?><?= $ed['detail'] ? ' · ' . e($ed['detail']) : '' ?></span>
      </li>
      <?php endforeach ?>
    </ol>
  </div>
</section>

<section class="section wrap" aria-labelledby="s-skills">
  <?= View::partial('partials/section-head', ['num' => '02', 'title' => 'Cosa faccio', 'id' => 's-skills']) ?>
  <ul class="skill-grid">
    <?php foreach (array_slice($skills, 0, 8) as $i => $s): ?>
    <li class="skill reveal"><span class="mono"><?= sprintf('%02d', $i + 1) ?></span><?= e($s) ?></li>
    <?php endforeach ?>
  </ul>
</section>

<?php if ($portfolio): ?>
<section class="section wrap" aria-labelledby="s-work">
  <?= View::partial('partials/section-head', ['num' => '03', 'title' => 'Portfolio', 'id' => 's-work', 'link' => '/portfolio/', 'linkLabel' => 'Tutti i lavori']) ?>
  <div class="card-grid">
    <?php foreach ($portfolio as $e) echo View::partial('partials/card', ['e' => $e]) ?>
  </div>
</section>
<?php endif ?>

<?php if ($projects): ?>
<section class="section wrap" aria-labelledby="s-projects">
  <?= View::partial('partials/section-head', ['num' => '04', 'title' => 'Progetti personali', 'id' => 's-projects', 'link' => '/progetti/', 'linkLabel' => 'Tutti i progetti']) ?>
  <div class="card-grid two">
    <?php foreach ($projects as $e) echo View::partial('partials/card', ['e' => $e]) ?>
  </div>
</section>
<?php endif ?>

<?php if ($cv): ?>
<section class="band" aria-labelledby="s-cv">
  <div class="wrap band-inner">
    <div>
      <p class="mono">Curriculum</p>
      <h2 id="s-cv"><?= e($d['cv_title'] ?? 'Scarica il mio curriculum') ?></h2>
      <p><?= e($d['cv_text'] ?? '') ?></p>
    </div>
    <a class="btn btn-dark" href="/cv/">Vai ai documenti <span aria-hidden="true">→</span></a>
  </div>
</section>
<?php endif ?>

<?php if ($posts): ?>
<section class="section wrap" aria-labelledby="s-blog">
  <?= View::partial('partials/section-head', ['num' => '05', 'title' => 'Dal blog', 'id' => 's-blog', 'link' => '/blog/', 'linkLabel' => 'Tutti gli articoli']) ?>
  <p class="section-intro reveal"><?= e($d['blog_intro'] ?? '') ?></p>
  <div class="post-list">
    <?php foreach ($posts as $e) echo View::partial('partials/post-row', ['e' => $e]) ?>
  </div>
</section>
<?php endif ?>

<section class="section wrap contact-cta" aria-labelledby="s-contact">
  <p class="mono reveal">06 — Contatti</p>
  <h2 id="s-contact" class="reveal"><?= e($d['contact_title'] ?? '') ?></h2>
  <p class="lead reveal"><?= e($d['contact_text'] ?? '') ?></p>
  <a class="huge-link reveal" href="/contatti/">Parliamone<span aria-hidden="true">.</span></a>
</section>
