<?php /** @var string $num @var string $title @var ?string $link @var ?string $linkLabel @var ?string $id */ ?>
<header class="section-head reveal">
  <span class="mono section-num"><?= e($num) ?></span>
  <h2 id="<?= e($id ?? '') ?>"><?= e($title) ?></h2>
  <?php if (!empty($link)): ?><a class="link-arrow" href="<?= e($link) ?>"><?= e($linkLabel ?? 'Vedi tutto') ?> <span aria-hidden="true">→</span></a><?php endif ?>
</header>
