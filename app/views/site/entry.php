<?php
/** @var array $entry @var array $d @var array $terms @var array $typeInfo @var ?array $prev @var ?array $next @var array $related */
use GF\Core\View;
use GF\Repositories\Content;
$isPost = $entry['type'] === 'post';
[$client, $role] = $isPost ? [$entry['title'], ''] : split_title($entry['title']);
$hasCover = $entry['cover_path'] && is_file(PUBLIC_PATH . '/media/' . $entry['cover_path']);
?>
<article class="entry">
  <header class="page-hero wrap">
    <p class="mono eyebrow rise"><span class="dot" aria-hidden="true"></span><?= e($role ?: $typeInfo['label']) ?></p>
    <h1 class="page-title<?= $isPost ? ' is-post' : '' ?> rise"><?= e($client) ?></h1>
    <dl class="entry-meta mono rise">
      <?php if (!empty($authors)): ?><div><dt><?= count($authors) > 1 ? 'Autori' : 'Autore' ?></dt><dd><?php foreach ($authors as $i => $a): ?><?= $i ? ($i === count($authors) - 1 ? ' e ' : ', ') : '' ?><a href="/autori/<?= e($a['slug']) ?>/" rel="author"><?= e($a['name']) ?></a><?php endforeach ?></dd></div><?php endif ?>
      <div><dt>Pubblicato</dt><dd><time datetime="<?= e(date('Y-m-d', strtotime($entry['published_at']))) ?>"><?= e(format_date($entry['published_at'])) ?></time></dd></div>
      <?php if ($isPost): ?><div><dt>Lettura</dt><dd><?= reading_time((string) $entry['body']) ?> min</dd></div><?php endif ?>
      <?php foreach (['client' => 'Cliente', 'year' => 'Anno', 'stack' => 'Tecnologie'] as $k => $label): if (!empty($d[$k])): ?>
        <div><dt><?= e($label) ?></dt><dd><?= e(is_array($d[$k]) ? implode(', ', $d[$k]) : (string) $d[$k]) ?></dd></div>
      <?php endif; endforeach ?>
      <?php if (!empty($d['url'])): ?><div><dt>Link</dt><dd><a href="<?= e(safe_url($d['url'])) ?>" rel="noopener" target="_blank">Visita ↗</a></dd></div><?php endif ?>
    </dl>
  </header>

  <?php if ($hasCover): ?>
  <figure class="wrap entry-cover reveal">
    <img src="/media/<?= e($entry['cover_path']) ?>" alt="<?= e($entry['cover_alt'] ?: $entry['title']) ?>" fetchpriority="high"<?= $entry['cover_w'] ? ' width="' . (int) $entry['cover_w'] . '" height="' . (int) $entry['cover_h'] . '"' : '' ?>>
  </figure>
  <?php endif ?>

  <?php if ($entry['type'] === 'podcast' && !empty($d['audio'])): ?>
  <div class="wrap episode-player">
    <p class="mono"><?= !empty($d['episode']) ? 'Episodio ' . (int) $d['episode'] . (!empty($d['season']) ? ' · Stagione ' . (int) $d['season'] : '') : 'Ascolta' ?><?= !empty($d['duration']) ? ' · ' . e($d['duration']) : '' ?></p>
    <audio controls preload="metadata" src="<?= e($d['audio']) ?>"></audio>
  </div>
  <?php endif ?>

  <div class="wrap">
    <div class="prose article-body"<?= module('copyprotect') ? ' data-protect' : '' ?>><?= $entry['body'] ?? '' ?></div>
    <?php if (!empty($supporters)): ?>
    <aside class="supported-by" aria-label="Sostenitori">
      <p class="mono">Con il sostegno di</p>
      <ul><?php foreach ($supporters as $sp): ?><li><a href="/sostenitori/<?= e($sp['slug']) ?>/"><?php if ($sp['logo_path']): ?><img src="/media/<?= e($sp['logo_path']) ?>" alt="" loading="lazy"><?php endif ?><span><?= e($sp['name']) ?></span></a></li><?php endforeach ?></ul>
    </aside>
    <?php endif ?>
    <?php if (module('pdf') || isset(SITE['license'])): ?>
    <div class="entry-tools">
      <?php if (isset(SITE['license'])): ?><p class="entry-license">© <?= e(date('Y', strtotime($entry['published_at']))) ?> <?= e(!empty($authors) ? implode(', ', array_column($authors, 'name')) : \GF\Repositories\Settings::get('site_name')) ?>. Testo rilasciato con licenza <?= SITE['license'] === 'CC BY 4.0' ? '<a href="https://creativecommons.org/licenses/by/4.0/deed.it" rel="license noopener" target="_blank">CC BY 4.0</a>' : e(SITE['license']) ?>: puoi condividerlo citando autore e fonte.</p><?php endif ?>
      <?php if (module('pdf')): ?><p><a class="btn-pdf" href="<?= e(Content::entryUrl($entry)) ?>pdf/" rel="nofollow">Scarica il PDF</a></p><?php endif ?>
    </div>
    <?php endif ?>
  </div>

  <nav class="wrap entry-nav" aria-label="Altri contenuti">
    <?php if ($prev): ?><a class="prev" href="<?= e(Content::entryUrl($prev)) ?>"><span class="mono">← Precedente</span><strong><?= e(split_title($prev['title'])[0]) ?></strong></a><?php else: ?><span></span><?php endif ?>
    <?php if ($next): ?><a class="next" href="<?= e(Content::entryUrl($next)) ?>"><span class="mono">Successivo →</span><strong><?= e(split_title($next['title'])[0]) ?></strong></a><?php endif ?>
  </nav>
</article>

<?php if ($related): ?>
<section class="section wrap" aria-labelledby="s-related">
  <?= View::partial('partials/section-head', ['num' => '→', 'title' => $isPost ? 'Continua a leggere' : 'Altri lavori', 'id' => 's-related', 'link' => '/' . $typeInfo['base'] . '/', 'linkLabel' => 'Archivio']) ?>
  <?php if ($isPost): ?>
    <div class="post-list"><?php foreach (array_slice($related, 0, 3) as $e) echo View::partial('partials/post-row', ['e' => $e]) ?></div>
  <?php else: ?>
    <div class="card-grid"><?php foreach (array_slice($related, 0, 3) as $e) echo View::partial('partials/card', ['e' => $e]) ?></div>
  <?php endif ?>
</section>
<?php endif ?>
