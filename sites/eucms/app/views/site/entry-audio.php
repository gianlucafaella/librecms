<?php
/**
 * LibreCMS: dettaglio di un episodio o di un brano, con riproduzione e coda.
 * @var array $entry @var array $d @var array $typeInfo @var ?array $track @var array $audioTerms @var string $audioTax
 * @var array $related @var array $relatedTracks @var ?array $prev @var ?array $next
 */
use GF\Core\View;
use GF\Modules\Audio;
use GF\Repositories\Content;
$isSong = $entry['type'] === 'song';
$base = Audio::TAX[$audioTax]['base'];
$cover = $track['cover'] ?? ($entry['cover_path'] ? '/media/' . $entry['cover_path'] : '');
?>
<article class="entry audio-entry">
  <header class="audio-head wrap"<?= $track ? ' data-tracklist' : '' ?>>
    <div class="audio-cover">
      <?php if ($cover): ?><img src="<?= e($cover) ?>" alt="<?= e($entry['cover_alt'] ?: $entry['title']) ?>" width="320" height="320" fetchpriority="high">
      <?php else: ?><span class="cover-gen v<?= cover_variant($entry['slug']) ?>" aria-hidden="true"><span><?= e(initials($entry['title'])) ?></span></span><?php endif ?>
    </div>
    <div class="audio-info">
      <p class="mono eyebrow"><span class="dot" aria-hidden="true"></span><?= $isSong ? 'Brano' : (!empty($d['episode']) ? 'Episodio ' . (int) $d['episode'] . (!empty($d['season']) ? ' · Stagione ' . (int) $d['season'] : '') : 'Episodio') ?></p>
      <h1 class="audio-title"><?= e($entry['title']) ?></h1>
      <?php if ($audioTerms): ?>
      <p class="audio-by"><?php foreach ($audioTerms as $i => $t): ?><?= $i ? ', ' : '' ?><a href="/<?= e($base) ?>/<?= e($t['slug']) ?>/"><?= e($t['name']) ?></a><?php endforeach ?></p>
      <?php endif ?>
      <p class="mono muted"><time datetime="<?= e(date('Y-m-d', strtotime($entry['published_at']))) ?>"><?= e(format_date($entry['published_at'])) ?></time><?= !empty($d['duration']) ? ' · ' . e($d['duration']) : '' ?><?= !empty($d['explicit']) ? ' · Esplicito' : '' ?></p>
      <?php if ($track): ?>
      <div class="audio-actions" data-track="<?= e(Audio::json($track)) ?>">
        <button type="button" class="btn btn-primary" data-play><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg> Ascolta</button>
        <button type="button" class="btn btn-ghost" data-enqueue>Aggiungi alla coda</button>
      </div>
      <noscript><audio controls preload="none" src="<?= e($track['src']) ?>"></audio></noscript>
      <?php else: ?><p class="muted">Audio non ancora disponibile.</p><?php endif ?>
    </div>
  </header>

  <?php if (trim(strip_tags((string) $entry['body'])) !== ''): ?>
  <div class="wrap"><div class="prose article-body"><?= $entry['body'] ?></div></div>
  <?php endif ?>

  <nav class="wrap entry-nav" aria-label="Altri contenuti">
    <?php if ($prev): ?><a class="prev" href="<?= e(Content::entryUrl($prev)) ?>"><span class="mono">← Precedente</span><strong><?= e($prev['title']) ?></strong></a><?php else: ?><span></span><?php endif ?>
    <?php if ($next): ?><a class="next" href="<?= e(Content::entryUrl($next)) ?>"><span class="mono">Successivo →</span><strong><?= e($next['title']) ?></strong></a><?php endif ?>
  </nav>
</article>

<?php if ($related): ?>
<section class="section-tight wrap" aria-labelledby="s-related">
  <?= View::partial('partials/section-head', ['num' => '→', 'title' => $isSong ? 'Altri brani' : 'Altri episodi', 'id' => 's-related', 'link' => '/' . $typeInfo['base'] . '/', 'linkLabel' => 'Archivio']) ?>
  <?= View::partial('partials/tracks', ['entries' => array_slice($related, 0, 3), 'tracks' => $relatedTracks]) ?>
</section>
<?php endif ?>
