<?php
/** Riga editoriale di un articolo. @var array $e */
use GF\Repositories\Content;
?>
<article class="post-row reveal">
  <a href="<?= e(Content::entryUrl($e)) ?>">
    <time class="mono" datetime="<?= e(date('Y-m-d', strtotime($e['published_at']))) ?>"><?= e(format_date($e['published_at'])) ?></time>
    <h3><?= e($e['title']) ?></h3>
    <span class="mono post-meta"><?= reading_time((string) $e['body']) ?> min</span>
    <span class="post-arrow" aria-hidden="true">↗</span>
  </a>
</article>
