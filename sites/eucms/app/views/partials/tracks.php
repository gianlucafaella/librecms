<?php
/**
 * Elenco di episodi o brani con riproduzione e coda (js/eu.js legge data-track).
 * @var array $entries @var array $tracks (id → traccia, da Audio::tracks)
 */
use GF\Modules\Audio;
use GF\Repositories\Content;
$playable = array_filter($entries, fn ($e) => isset($tracks[(int) $e['id']]));
?>
<div class="tracklist" data-tracklist>
  <?php if (count($playable) > 1): ?><p class="tracklist-head"><button type="button" class="btn btn-primary btn-small" data-play-all><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg> Riproduci tutto</button></p><?php endif ?>
  <ol class="tracks">
    <?php foreach (array_values($entries) as $i => $e): $t = $tracks[(int) $e['id']] ?? null; ?>
    <li class="track"<?= $t ? ' data-track="' . e(Audio::json($t)) . '"' : '' ?>>
      <span class="track-n mono" aria-hidden="true"><?= $i + 1 ?></span>
      <?php if ($t): ?>
      <button type="button" class="track-play" data-play aria-label="Riproduci «<?= e($e['title']) ?>»"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg></button>
      <?php else: ?><span class="track-play is-empty" title="Audio non disponibile"></span><?php endif ?>
      <?php if ($t && $t['cover']): ?><img class="track-cover" src="<?= e($t['cover']) ?>" alt="" width="48" height="48" loading="lazy"><?php else: ?><span class="track-cover cover-gen v<?= cover_variant($e['slug']) ?>" aria-hidden="true"><span><?= e(initials($e['title'])) ?></span></span><?php endif ?>
      <span class="track-main">
        <a href="<?= e(Content::entryUrl($e)) ?>"><?= e($e['title']) ?></a>
        <span class="track-by"><?= e($t['by'] ?? '') ?></span>
      </span>
      <span class="track-dur mono"><?= e($t['duration'] ?? '') ?></span>
      <?php if ($t): ?><button type="button" class="track-add" data-enqueue aria-label="Aggiungi «<?= e($e['title']) ?>» alla coda"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M11 5h2v6h6v2h-6v6h-2v-6H5v-2h6z"/></svg></button><?php endif ?>
    </li>
    <?php endforeach ?>
  </ol>
</div>
