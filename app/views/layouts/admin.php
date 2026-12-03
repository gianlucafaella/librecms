<?php
/** @var ?array $user @var string $title @var string $content @var ?string $flash @var string $flashType */
use GF\Core\Csrf;
use GF\Repositories\Content;
$path = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/');
$isAuthor = ($user['role'] ?? '') === 'author';
$eu = isset(SITE['editions']);
$nav = [
    ['/admin', 'Dashboard', !$isAuthor],
    ...array_map(fn ($t, $info) => ['/admin/contenuti/' . $t, $info['plural'], true], array_keys(Content::types()), Content::types()),
    ['/admin/pagine', 'Pagine', !$isAuthor],
    ['/admin/categorie', 'Categorie', module('homesections') && !$isAuthor],
    ['/admin/serie', 'Serie', module('podcast') && !$isAuthor],
    ['/admin/artisti', 'Artisti', module('music') && !$isAuthor],
    ['/admin/menu', 'Menu', module('menu') && !$isAuthor],
    ['/admin/autori', 'Autori', module('authors') && !$isAuthor],
    ['/admin/media', 'Media', true],
    ['/admin/collaborazioni', 'Collaborazioni', module('collaborations') && ($user['role'] ?? '') === 'admin'],
    ['/admin/sostenitori', 'Sostenitori', module('supporters') && !$isAuthor],
    ['/admin/donazioni', 'Donazioni', module('stripe') && ($user['role'] ?? '') === 'admin'],
    ['/admin/prodotti', 'Prodotti', module('shop') && !$isAuthor],
    ['/admin/ordini', 'Ordini', module('shop') && ($user['role'] ?? '') === 'admin'],
    ['/admin/negozio', 'Negozio', module('shop') && ($user['role'] ?? '') === 'admin'],
    ['/admin/aspetto', 'Aspetto', \GF\Core\Edition::configurable() && ($user['role'] ?? '') === 'admin'],
    ['/admin/moduli', 'Moduli', \GF\Core\Edition::configurable() && ($user['role'] ?? '') === 'admin'],
    ['/admin/email', 'Email', \GF\Core\Edition::configurable() && ($user['role'] ?? '') === 'admin'],
    ['/admin/impostazioni', 'Impostazioni', ($user['role'] ?? '') === 'admin'],
    ['/admin/redirect', 'Redirect', ($user['role'] ?? '') === 'admin'],
    ['/admin/utenti', 'Utenti', ($user['role'] ?? '') === 'admin'],
    ['/admin/registro', 'Registro attività', ($user['role'] ?? '') === 'admin'],
    ['/admin/sistema', 'Sistema', ($user['role'] ?? '') === 'admin'],
    ['/admin/benvenuto', 'Guida', $eu && ($user['role'] ?? '') === 'admin'],
    ['/admin/security', 'Sicurezza', true],
];
?><!doctype html>
<html lang="it" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> — <?= $eu ? e(SITE['product']) : 'CMS' ?></title>
<link rel="icon" href="/assets/img/<?= $eu ? 'librecms-favicon' : 'favicon' ?>.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
<script src="<?= e(asset('js/theme.js')) ?>"></script>
<script src="<?= e(asset('js/vendor/qrcode.js')) ?>" defer></script>
<script src="<?= e(asset('js/qr.js')) ?>" defer></script>
<?php if ($user): ?>
<script src="<?= e(asset('js/editor.js')) ?>" defer></script>
<script src="<?= e(asset('js/builder.js')) ?>" defer></script>
<script src="<?= e(asset('js/admin.js')) ?>" defer></script>
<?php endif ?>
</head>
<body class="admin<?= $eu ? ' eu' : '' ?><?= $user ? '' : ' admin-auth' ?>">
<?php if ($user): ?>
<div class="adm-shell">
  <aside class="adm-side">
    <?php if ($eu): ?><a class="brand" href="/admin"><img class="brand-logo on-dark" src="/assets/img/librecms-logo-dark.svg" alt="<?= e(SITE['product']) ?> — Dashboard" width="160" height="43"><img class="brand-logo on-light" src="/assets/img/librecms-logo.svg" alt="<?= e(SITE['product']) ?> — Dashboard" width="160" height="43"></a>
    <?php else: ?><a class="brand" href="/admin"><span class="brand-mark"><?= e(SITE['brand'] ?? 'LibreCMS') ?></span><span class="brand-name">CMS</span></a><?php endif ?>
    <nav aria-label="Area riservata">
      <ul>
        <?php foreach ($nav as [$href, $label, $visible]): if (!$visible) continue;
          $active = $href === '/admin' ? $path === '/admin' : str_starts_with($path, $href); ?>
        <li><a href="<?= e($href) ?>"<?= $active ? ' aria-current="page"' : '' ?>><?= e($label) ?></a></li>
        <?php endforeach ?>
      </ul>
    </nav>
    <div class="adm-user">
      <p><strong><?= e($user['display_name']) ?></strong><br><span class="mono muted"><?= e(['admin' => 'Amministratore', 'author' => 'Autore'][$user['role']] ?? 'Editor') ?></span></p>
      <a class="mono" href="/" target="_blank" rel="noopener">Vedi il sito ↗</a>
      <form method="post" action="/admin/logout"><?= Csrf::field() ?><button class="linkish mono">Esci</button></form>
    </div>
  </aside>
  <main class="adm-main" id="main">
    <h1 class="adm-title"><?= e($title) ?></h1>
    <?php if ($flash): ?><div class="alert <?= e($flashType) ?>" role="status"><?= e($flash) ?></div><?php endif ?>
    <?= $content ?>
  </main>
</div>
<?php else: ?>
<main class="auth-box" id="main">
  <?php if ($eu): ?><p><img class="brand-logo big on-dark" src="/assets/img/librecms-logo-dark.svg" alt="<?= e(SITE['product']) ?>" width="192" height="52"><img class="brand-logo big on-light" src="/assets/img/librecms-logo.svg" alt="<?= e(SITE['product']) ?>" width="192" height="52"></p>
  <?php else: ?><p class="brand-mark big"><?= e(SITE['brand'] ?? 'LibreCMS') ?></p><?php endif ?>
  <h1><?= e($title) ?></h1>
  <?php if ($flash): ?><div class="alert <?= e($flashType) ?>" role="status"><?= e($flash) ?></div><?php endif ?>
  <?= $content ?>
</main>
<?php endif ?>
</body>
</html>
