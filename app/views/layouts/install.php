<?php use GF\Controllers\InstallController; /** @var string $content @var int $step @var ?string $error */ ?><!doctype html>
<html lang="it" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Installazione — <?= e(InstallController::STEPS[$step]) ?></title>
<link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/install.css')) ?>">
<?php if (isset(SITE['editions'])): ?><link rel="icon" href="/assets/img/librecms-favicon.svg" type="image/svg+xml"><link rel="stylesheet" href="<?= e(asset('css/eu.css')) ?>"><?php endif ?>
<script src="<?= e(asset('js/vendor/qrcode.js')) ?>" defer></script>
<script src="<?= e(asset('js/qr.js')) ?>" defer></script>
</head>
<body class="install">
<div class="install-shell">
  <aside class="install-aside">
    <?php if (isset(SITE['editions'])): ?><p><img class="install-logo" src="/assets/img/librecms-logo-dark.svg" alt="<?= e(SITE['product']) ?>" width="192" height="52"></p>
    <?php else: ?><p class="brand-mark"><?= e(SITE['brand'] ?? 'LibreCMS') ?></p><?php endif ?>
    <p class="mono muted">Installazione <?= e(SITE['product'] ?? 'CMS') ?> · v<?= e(GF_VERSION) ?></p>
    <ol class="steps">
      <?php foreach (InstallController::STEPS as $n => $label): ?>
      <li class="<?= $n < $step ? 'done' : ($n === $step ? 'current' : '') ?>"<?= $n === $step ? ' aria-current="step"' : '' ?>><span class="mono"><?= sprintf('%02d', $n) ?></span><?= e($label) ?></li>
      <?php endforeach ?>
    </ol>
  </aside>
  <main class="install-main">
    <p class="mono eyebrow"><span class="dot"></span>Passaggio <?= $step ?> di 8</p>
    <h1><?= e(InstallController::STEPS[$step]) ?></h1>
    <?php if ($error): ?><div class="alert" role="alert"><?= e($error) ?></div><?php endif ?>
    <?= $content ?>
  </main>
</div>
</body>
</html>
