<?php /** @var int $code @var string $title @var string $text */ ?>
<section class="wrap error-page">
  <p class="error-code" aria-hidden="true"><?= (int) $code ?></p>
  <h1 class="page-title"><?= e($title) ?><span class="accent">.</span></h1>
  <p class="lead"><?= e($text) ?></p>
  <a class="btn btn-primary" href="/">Torna alla home <span aria-hidden="true">→</span></a>
</section>
