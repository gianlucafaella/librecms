<?php
/** Ricerca nel catalogo. @var string $q @var array $results @var array $terms @var array $tracks */
use GF\Core\View;
use GF\Modules\Audio;
use GF\Repositories\Content;
$audio = array_values(array_filter($results, fn ($e) => in_array($e['type'], ['podcast', 'song'], true)));
$other = array_values(array_filter($results, fn ($e) => !in_array($e['type'], ['podcast', 'song'], true)));
?>
<header class="page-hero wrap">
  <h1 class="page-title">Cerca<span class="accent" aria-hidden="true">.</span></h1>
  <form class="big-search" action="/cerca/" method="get" role="search">
    <label class="sr-only" for="sq">Cerca nel catalogo</label>
    <input id="sq" name="q" type="search" value="<?= e($q) ?>" placeholder="Titolo, serie, artista" autocomplete="off" minlength="2" maxlength="100">
    <button class="btn btn-primary">Cerca</button>
  </form>
</header>
<section class="wrap section-tight" aria-live="polite">
  <?php if ($q === ''): ?>
    <p class="muted">Scrivi almeno due lettere.</p>
  <?php elseif (!$results && !$terms): ?>
    <p>Nessun risultato per «<?= e($q) ?>».</p>
  <?php else: ?>
    <p class="muted"><?= count($results) + count($terms) ?> risultati per «<?= e($q) ?>»</p>
    <?php foreach (Audio::TAX as $tax => $t): $rows = array_values(array_filter($terms, fn ($r) => $r['taxonomy'] === $tax)); if (!$rows) continue; ?>
    <h2 class="eu-h2"><?= e($t['plural']) ?></h2>
    <ul class="tiles<?= $tax === 'artist' ? ' is-round' : '' ?>">
      <?php foreach ($rows as $r): ?>
      <li class="tile"><a href="/<?= e($t['base']) ?>/<?= e($r['slug']) ?>/">
        <?php if ($r['cover_path']): ?><img src="/media/<?= e($r['cover_path']) ?>" alt="" loading="lazy" width="300" height="300"><?php else: ?><span class="tile-gen cover-gen v<?= cover_variant($r['slug']) ?>" aria-hidden="true"><span><?= e(initials($r['name'])) ?></span></span><?php endif ?>
        <strong><?= e($r['name']) ?></strong></a></li>
      <?php endforeach ?>
    </ul>
    <?php endforeach ?>
    <?php if ($audio): ?><h2 class="eu-h2">Episodi e brani</h2><?= View::partial('partials/tracks', ['entries' => $audio, 'tracks' => $tracks]) ?><?php endif ?>
    <?php if ($other): ?>
    <h2 class="eu-h2">Altri contenuti</h2>
    <ul class="result-list"><?php foreach ($other as $e): ?><li><a href="<?= e(Content::entryUrl($e)) ?>"><?= e($e['title']) ?></a> <span class="mono muted"><?= e(Content::types()[$e['type']]['label']) ?></span></li><?php endforeach ?></ul>
    <?php endif ?>
  <?php endif ?>
</section>
