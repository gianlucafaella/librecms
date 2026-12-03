<?php
/** @var array $site @var array $seo @var array $menu @var string $body */
$canonical = $seo['canonical'] ? url($seo['canonical']) : null;
$current = '/' . trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/') . '/';
$socials = json_data($site['socials'] ?? null);
?><!doctype html>
<html lang="it" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($seo['title']) ?></title>
<meta name="description" content="<?= e($seo['description']) ?>">
<?php if ($canonical): ?><link rel="canonical" href="<?= e($canonical) ?>"><?php endif ?>
<?php if ($seo['noindex']): ?><meta name="robots" content="noindex, follow"><?php endif ?>
<meta name="robots" content="noai, noimageai">
<meta name="color-scheme" content="dark light">
<meta name="theme-color" content="#111111" media="(prefers-color-scheme: dark)">
<meta name="theme-color" content="#EFEEEB" media="(prefers-color-scheme: light)">
<meta property="og:type" content="<?= e($seo['type']) ?>">
<meta property="og:title" content="<?= e($seo['title']) ?>">
<meta property="og:description" content="<?= e($seo['description']) ?>">
<meta property="og:locale" content="it_IT">
<meta property="og:site_name" content="<?= e($site['site_name'] ?? '') ?>">
<?php if ($canonical): ?><meta property="og:url" content="<?= e($canonical) ?>"><?php endif ?>
<?php if ($seo['image']): ?><meta property="og:image" content="<?= e(url($seo['image'])) ?>"><?php endif ?>
<meta name="twitter:card" content="summary_large_image">
<link rel="alternate" type="application/rss+xml" title="Blog" href="/feed/">
<link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml">
<link rel="preload" href="/assets/fonts/zen-maru-gothic-700.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
<script src="<?= e(asset('js/theme.js')) ?>"></script>
<script src="<?= e(asset('js/site.js')) ?>" defer></script>
<?php foreach ($seo['jsonld'] as $ld): ?>
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<?php endforeach ?>
</head>
<body class="<?= e($bodyClass) ?>">
<a class="skip" href="#main">Vai al contenuto</a>
<?php if ($seo['preview']): ?><div class="preview-bar mono" role="status">Anteprima — questa versione potrebbe non essere pubblicata</div><?php endif ?>
<header class="site-header">
  <div class="wrap header-inner">
    <a class="brand" href="/" aria-label="<?= e($site['site_name'] ?? '') ?> — Home">
      <span class="brand-mark"><?= e($site['brand'] ?? 'LibreCMS') ?></span>
      <span class="brand-name"><?= e($site['site_name'] ?? '') ?></span>
    </a>
    <?php ob_start() ?>
      <?php foreach ($menu as $item): $href = '/' . $item['slug'] . '/'; ?>
      <li><a href="<?= e($href) ?>"<?= str_starts_with($current, $href) ? ' aria-current="page"' : '' ?>><?= e($item['title']) ?></a></li>
      <?php endforeach ?>
    <?php $items = ob_get_clean() ?>
    <nav class="nav nav-desktop" aria-label="Principale"><ul class="nav-list"><?= $items ?></ul></nav>
    <details class="nav-toggle">
      <summary><span class="sr-only">Menu</span><span class="burger" aria-hidden="true"></span></summary>
      <nav aria-label="Principale (mobile)"><ul class="nav-list nav-mobile"><?= $items ?></ul></nav>
    </details>
    <button class="theme-toggle" type="button" data-theme-toggle aria-label="Cambia tema chiaro/scuro" hidden>
      <span class="theme-icon" aria-hidden="true"></span>
    </button>
  </div>
</header>

<main id="main">
<?php if (!empty($seo['breadcrumbs']) && count($seo['breadcrumbs']) > 1): ?>
  <nav class="wrap breadcrumbs" aria-label="Breadcrumb">
    <ol>
      <?php foreach ($seo['breadcrumbs'] as $i => [$label, $href]): ?>
      <li><?php if ($i < count($seo['breadcrumbs']) - 1): ?><a href="<?= e($href) ?>"><?= e($label) ?></a><?php else: ?><span aria-current="page"><?= e($label) ?></span><?php endif ?></li>
      <?php endforeach ?>
    </ol>
  </nav>
<?php endif ?>
<?= $body ?>
</main>

<footer class="site-footer">
  <div class="wrap">
    <div class="footer-cta">
      <p class="mono">Scrivimi</p>
      <a class="footer-mail" href="mailto:<?= e($site['email'] ?? '') ?>"><?= e($site['email'] ?? '') ?></a>
    </div>
    <div class="footer-grid">
      <div>
        <span class="brand-mark big"><?= e($site['brand'] ?? 'LibreCMS') ?></span>
        <p class="muted"><?= e($site['tagline'] ?? '') ?></p>
      </div>
      <nav aria-label="Sezioni">
        <p class="mono label">Sezioni</p>
        <ul><?php foreach ($menu as $item): ?><li><a href="/<?= e($item['slug']) ?>/"><?= e($item['title']) ?></a></li><?php endforeach ?></ul>
      </nav>
      <nav aria-label="Social">
        <p class="mono label">Social</p>
        <ul><?php foreach ($socials as $s): ?><li><a href="<?= e(safe_url($s['url'])) ?>" rel="me noopener" target="_blank"><?= e($s['label']) ?> ↗</a></li><?php endforeach ?></ul>
      </nav>
      <nav aria-label="Note legali">
        <p class="mono label">Legale</p>
        <ul>
          <li><a href="/privacy-policy/">Privacy Policy</a></li>
          <li><a href="/cookie-policy-ue/">Cookie Policy</a></li>
          <li><a href="/data-hosted-in-eu/">Data Hosted in EU</a></li>
        </ul>
      </nav>
    </div>
    <p class="footer-notice"><?= e($site['footer_notice'] ?? '') ?></p>
    <p class="footer-bottom mono"><span>© <?= date('Y') ?> <?= e($site['site_name'] ?? '') ?></span><span>Data hosted in EU · Nessun cookie di profilazione</span></p>
  </div>
</footer>
</body>
</html>
