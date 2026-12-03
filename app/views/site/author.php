<?php
/** Modulo authors: pagina pubblica dell'autore. @var array $author @var array $entries */
use GF\Core\View;
?>
<header class="page-hero wrap">
  <p class="mono eyebrow rise"><span class="dot" aria-hidden="true"></span>Autore</p>
  <h1 class="page-title rise"><?= e($author['name']) ?><span class="accent" aria-hidden="true">.</span></h1>
  <?php if (!empty($author['bio'])): ?><div class="lead prose rise"><?= $author['bio'] ?></div><?php endif ?>
</header>
<section class="wrap section-tight" aria-label="Contenuti di <?= e($author['name']) ?>">
  <?php if ($entries): ?>
    <div class="post-list"><?php foreach ($entries as $e) echo View::partial('partials/post-row', ['e' => $e]) ?></div>
  <?php else: ?>
    <p class="muted">Nessun contenuto pubblicato per ora.</p>
  <?php endif ?>
</section>
