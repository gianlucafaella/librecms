<?php
/**
 * LibreCMS: layout pubblico unico per le tre configurazioni. Marchio (nome, logo, favicon, colori) dalle impostazioni.
 * Nella configurazione Podcast il player resta fisso in basso e la navigazione interna sostituisce solo <main>
 * (js/eu.js), così l'audio non si interrompe.
 * @var array $site @var array $seo @var array $menu @var ?array $nav @var string $body @var string $bodyClass
 */
use GF\Core\Edition;
use GF\Services\Branding;

$canonical = $seo['canonical'] ? url($seo['canonical']) : null;
$current = '/' . trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/') . '/';
$socials = json_data($site['socials'] ?? null);
$edition = Edition::current();
$audio = module('podcast') || module('music');
$name = $site['site_name'] ?? '';
$customLogo = ($site['brand_logo'] ?? '') !== '';

// Voci del menu: modulo menu o pagine «nel menu»; nascoste quelle dei moduli spenti.
$items = $nav ?? array_map(fn ($p) => ['label' => $p['title'], 'url' => '/' . $p['slug'] . '/', 'children' => []], $menu);
$items = array_values(array_filter($items, fn ($i) => ($i['url'] ?? '') === '' ? !empty($i['children']) : Edition::urlEnabled((string) $i['url'])));
$legal = array_values(array_filter([['privacy-policy', 'Privacy'], ['cookie-policy', 'Cookie']], fn ($l) => \GF\Repositories\Content::page($l[0])));
?><!doctype html>
<html lang="it" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($seo['title']) ?></title>
<meta name="description" content="<?= e($seo['description']) ?>">
<?php if ($canonical): ?><link rel="canonical" href="<?= e($canonical) ?>"><?php endif ?>
<?php if ($seo['noindex']): ?><meta name="robots" content="noindex, follow"><?php endif ?>
<meta name="color-scheme" content="dark light">
<meta name="theme-color" content="<?= e(Branding::primary()) ?>">
<meta property="og:type" content="<?= e($seo['type']) ?>">
<meta property="og:title" content="<?= e($seo['title']) ?>">
<meta property="og:description" content="<?= e($seo['description']) ?>">
<meta property="og:locale" content="it_IT">
<meta property="og:site_name" content="<?= e($name) ?>">
<?php if ($canonical): ?><meta property="og:url" content="<?= e($canonical) ?>"><?php endif ?>
<?php if ($seo['image']): ?><meta property="og:image" content="<?= e(url($seo['image'])) ?>"><?php endif ?>
<meta name="twitter:card" content="summary_large_image">
<?php if (isset(\GF\Repositories\Content::types()['post'])): ?><link rel="alternate" type="application/rss+xml" title="<?= e($name) ?>" href="/feed/"><?php endif ?>
<?php if (module('podcast')): ?><link rel="alternate" type="application/rss+xml" title="<?= e($name) ?> — Podcast" href="/podcast/feed.xml"><?php endif ?>
<link rel="icon" href="<?= e(Branding::favicon()) ?>"<?= str_ends_with(Branding::favicon(), '.svg') ? ' type="image/svg+xml"' : '' ?>>
<link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/eu.css')) ?>">
<link rel="stylesheet" href="/brand.css?v=<?= e(Branding::version()) ?>">
<?php if (is_file(PUBLIC_PATH . '/assets/css/custom.css')): ?><link rel="stylesheet" href="<?= e(asset('css/custom.css')) ?>"><?php endif ?>
<script src="<?= e(asset('js/theme.js')) ?>"></script>
<script src="<?= e(asset('js/site.js')) ?>" defer></script>
<?php if ($audio): ?><script src="<?= e(asset('js/eu.js')) ?>" defer></script><?php endif ?>
<?php if (str_contains((string) $bodyClass, 'has-builder')): ?><link rel="stylesheet" href="<?= e(asset('css/builder.css')) ?>"><script src="<?= e(asset('js/builder-site.js')) ?>" defer></script><?php endif ?>
<?php if (module('shop') && preg_match('/has-(shop|builder)|is-home/', (string) $bodyClass)): ?><link rel="stylesheet" href="<?= e(asset('css/shop.css')) ?>"><script src="<?= e(asset('js/shop.js')) ?>" defer></script><?php endif ?>
<?php foreach ($seo['jsonld'] as $ld): ?>
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<?php endforeach ?>
</head>
<body class="eu edition-<?= e($edition ?? 'none') ?> <?= e($bodyClass) ?>"<?= $edition === 'podcast' ? ' data-spa' : '' ?>>
<a class="skip" href="#main">Vai al contenuto</a>
<?php if ($seo['preview']): ?><div class="preview-bar mono" role="status">Anteprima — questa versione potrebbe non essere pubblicata</div><?php endif ?>
<header class="site-header">
  <div class="wrap header-inner">
    <a class="brand eu-brand" href="/" aria-label="<?= e($name) ?> — Home">
      <?php if ($customLogo): ?>
        <img class="brand-logo" src="<?= e(Branding::logo()) ?>" alt="" height="40">
      <?php else: ?>
        <img class="brand-icon" src="<?= e(Branding::favicon()) ?>" alt="" width="36" height="36">
        <span class="brand-name"><?= e($name) ?></span>
      <?php endif ?>
    </a>
    <?php ob_start() ?>
      <?php foreach ($items as $it): $href = (string) ($it['url'] ?? ''); ?>
      <li<?= !empty($it['children']) ? ' class="has-sub"' : '' ?>>
        <?php if ($href !== ''): ?><a href="<?= e(safe_url($href)) ?>"<?= $href !== '/' && str_starts_with($current, $href) ? ' aria-current="page"' : '' ?>><?= e($it['label']) ?></a><?php else: ?><span><?= e($it['label']) ?></span><?php endif ?>
        <?php if (!empty($it['children'])): ?>
        <ul class="sub"><?php foreach ($it['children'] as $c): if (!Edition::urlEnabled((string) $c['url'])) continue; ?><li<?= !empty($c['depth']) ? ' class="is-sub"' : '' ?>><a href="<?= e(safe_url((string) $c['url'])) ?>"><?= e($c['label']) ?></a></li><?php endforeach ?></ul>
        <?php endif ?>
      </li>
      <?php endforeach ?>
    <?php $navHtml = ob_get_clean() ?>
    <nav class="nav nav-desktop" aria-label="Principale"><ul class="nav-list"><?= $navHtml ?></ul></nav>
    <?php if ($edition === 'podcast'): ?>
    <form class="header-search" action="/cerca/" method="get" role="search">
      <label class="sr-only" for="hq">Cerca nel catalogo</label>
      <input id="hq" name="q" type="search" placeholder="Cerca podcast, brani, artisti" autocomplete="off">
    </form>
    <?php endif ?>
    <details class="nav-toggle">
      <summary><span class="sr-only">Menu</span><span class="burger" aria-hidden="true"></span></summary>
      <nav aria-label="Principale (mobile)"><ul class="nav-list nav-mobile"><?= $navHtml ?></ul></nav>
    </details>
    <button class="theme-toggle" type="button" data-theme-toggle aria-label="Cambia tema chiaro/scuro" hidden>
      <span class="theme-icon" aria-hidden="true"></span>
    </button>
  </div>
</header>

<main id="main" tabindex="-1">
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

<footer class="site-footer eu-footer">
  <div class="wrap">
    <div class="footer-grid">
      <div>
        <p class="footer-name"><?= e($name) ?></p>
        <p class="muted"><?= e($site['tagline'] ?? '') ?></p>
        <?php if (!empty($site['email'])): ?><p><a href="mailto:<?= e($site['email']) ?>"><?= e($site['email']) ?></a></p><?php endif ?>
      </div>
      <nav aria-label="Sezioni">
        <p class="mono label">Sezioni</p>
        <ul><?php foreach ($items as $it): if (($it['url'] ?? '') === '') continue; ?><li><a href="<?= e(safe_url((string) $it['url'])) ?>"><?= e($it['label']) ?></a></li><?php endforeach ?></ul>
      </nav>
      <?php if ($socials): ?>
      <nav aria-label="Social">
        <p class="mono label">Social</p>
        <ul><?php foreach ($socials as $s): ?><li><a href="<?= e(safe_url($s['url'])) ?>" rel="me noopener" target="_blank"><?= e($s['label']) ?> ↗</a></li><?php endforeach ?></ul>
      </nav>
      <?php endif ?>
      <?php if ($legal): ?>
      <nav aria-label="Note legali">
        <p class="mono label">Legale</p>
        <ul><?php foreach ($legal as [$slug, $label]): ?><li><a href="/<?= e($slug) ?>/"><?= e($label) ?></a></li><?php endforeach ?></ul>
      </nav>
      <?php endif ?>
    </div>
    <?php if (!empty($site['footer_notice'])): ?><p class="footer-notice"><?= e($site['footer_notice']) ?></p><?php endif ?>
    <p class="footer-bottom mono"><span>© <?= date('Y') ?> <?= e($name) ?></span><span>Realizzato con <a href="https://librecms.eu" rel="noopener">LibreCMS</a></span></p>
  </div>
</footer>

<?php if ($audio): ?>
<div class="player" data-player hidden>
  <audio data-audio preload="metadata"></audio>
  <div class="player-track">
    <img data-p-cover alt="" width="48" height="48" hidden>
    <div class="player-meta"><a data-p-title href="/">—</a><span data-p-by></span></div>
  </div>
  <div class="player-main">
    <div class="player-controls">
      <button type="button" class="p-btn" data-p-prev aria-label="Traccia precedente"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 5h2v14H6zM20 5v14L9 12z"/></svg></button>
      <button type="button" class="p-btn p-play" data-p-play aria-label="Riproduci"><svg class="i-play" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg><svg class="i-pause" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 5h4v14H7zM13 5h4v14h-4z"/></svg></button>
      <button type="button" class="p-btn" data-p-next aria-label="Traccia successiva"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 5h2v14h-2zM4 5l11 7-11 7z"/></svg></button>
    </div>
    <div class="player-seek">
      <span class="mono" data-p-cur>0:00</span>
      <input type="range" data-p-seek min="0" max="1000" step="1" value="0" aria-label="Avanzamento">
      <span class="mono" data-p-dur>0:00</span>
    </div>
  </div>
  <div class="player-side">
    <label class="p-vol"><span class="sr-only">Volume</span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9h4l5-4v14l-5-4H4zM16 8.5a5 5 0 0 1 0 7"/></svg><input type="range" data-p-vol min="0" max="100" step="1" value="100" aria-label="Volume"></label>
    <button type="button" class="p-btn p-queue-btn" data-p-queue-toggle aria-expanded="false" aria-controls="eu-queue"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h12v2H4zM4 11h12v2H4zM4 16h8v2H4zM18 13v6l4-3z"/></svg><span class="sr-only">Coda di ascolto</span><span class="p-count" data-p-count>0</span></button>
  </div>
  <section class="queue" id="eu-queue" data-p-queue hidden aria-label="Coda di ascolto">
    <div class="queue-head"><h2>Coda di ascolto</h2><button type="button" class="linkish" data-p-clear>Svuota</button></div>
    <ol class="queue-list" data-p-list></ol>
  </section>
  <p class="sr-only" aria-live="polite" data-p-live></p>
</div>
<?php endif ?>
</body>
</html>
