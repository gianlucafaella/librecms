<?php /** @var string $title @var ?string $kicker @var ?string $intro (HTML fidato dal CMS) */ ?>
<header class="page-hero wrap">
  <?php if (!empty($kicker)): ?><p class="mono eyebrow rise"><span class="dot" aria-hidden="true"></span><?= e($kicker) ?></p><?php endif ?>
  <h1 class="page-title rise"><?= e($title) ?><span class="accent" aria-hidden="true">.</span></h1>
  <?php if (!empty($intro)): ?><div class="lead prose rise"><?= $intro ?></div><?php endif ?>
</header>
