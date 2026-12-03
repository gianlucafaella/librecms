<?php
use GF\Core\Csrf;
use GF\Repositories\Content;
/** @var array $stats @var int $pages @var int $media @var array $recent @var array $drafts @var array $cache @var array $system @var array $logins @var int $codesLeft */
$status = fn (array $r) => $r['status'] === 'draft' ? 'Bozza' : (strtotime($r['published_at']) > time() ? 'Programmato' : 'Pubblicato');
?>
<?php if ($codesLeft < 4): ?>
<div class="alert error" role="alert">Ti restano <?= $codesLeft ?> codici di recupero. <a href="/admin/security">Rigenerali</a>.</div>
<?php endif ?>
<div class="cards">
  <?php foreach (Content::types() as $type => $info): $s = $stats[$type] ?? ['live' => 0, 'scheduled' => 0, 'drafts' => 0]; ?>
  <a class="card stat" href="/admin/contenuti/<?= e($type) ?>">
    <span class="mono muted"><?= e($info['plural']) ?></span>
    <strong><?= (int) $s['live'] ?></strong>
    <span class="small muted"><?= (int) $s['drafts'] ?> bozze · <?= (int) $s['scheduled'] ?> programmati</span>
  </a>
  <?php endforeach ?>
  <a class="card stat" href="/admin/pagine"><span class="mono muted">Pagine</span><strong><?= $pages ?></strong><span class="small muted">strutturate</span></a>
  <a class="card stat" href="/admin/media"><span class="mono muted">Media</span><strong><?= $media ?></strong><span class="small muted">file</span></a>
</div>

<div class="cols">
  <section class="panel">
    <h2>Modificati di recente</h2>
    <table class="table">
      <tbody>
      <?php foreach ($recent as $r): ?>
        <tr>
          <td><a href="/admin/contenuti/<?= e($r['type']) ?>/<?= (int) $r['id'] ?>"><?= e($r['title']) ?></a><br><span class="small muted"><?= e(Content::types()[$r['type']]['label'] ?? $r['type']) ?></span></td>
          <td><span class="badge <?= e($r['status']) ?>"><?= e($status($r)) ?></span></td>
          <td class="small muted"><?= e(format_date($r['updated_at'])) ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
    <?php if ($drafts): ?>
    <h2>Bozze</h2>
    <ul class="plain">
      <?php foreach ($drafts as $d): ?><li><a href="/admin/contenuti/<?= e($d['type']) ?>/<?= (int) $d['id'] ?>"><?= e($d['title']) ?></a> <span class="small muted">· <?= e(format_date($d['updated_at'])) ?></span></li><?php endforeach ?>
    </ul>
    <?php endif ?>
  </section>

  <div class="stack">
    <section class="panel">
      <h2>Azioni rapide</h2>
      <p class="actions">
        <?php $first = true; foreach (Content::types() as $t => $ti): ?>
        <a class="btn<?= $first ? ' btn-primary' : '' ?>" href="/admin/contenuti/<?= e($t) ?>/nuovo">Nuovo <?= e(mb_strtolower($ti['label'])) ?></a>
        <?php $first = false; endforeach ?>
      </p>
      <form method="post" action="/admin/cache/svuota" class="inline">
        <?= Csrf::field() ?>
        <span class="small muted">Cache: <?= (int) $cache['pages'] ?> pagine, <?= round($cache['bytes'] / 1024) ?> KB</span>
        <button class="btn btn-small">Svuota cache</button>
      </form>
    </section>
    <section class="panel">
      <h2>Stato del sistema</h2>
      <table class="table compact">
        <?php foreach ($system as [$label, $value, $ok]): ?>
        <tr><th scope="row"><?= e($label) ?></th><td><span class="dot <?= $ok ? 'ok' : 'warn' ?>" aria-hidden="true"></span> <?= e($value) ?></td></tr>
        <?php endforeach ?>
      </table>
    </section>
    <section class="panel">
      <h2>Ultimi accessi</h2>
      <ul class="plain small">
        <?php foreach ($logins as $l): ?>
        <li><span class="badge <?= str_ends_with($l['action'], 'success') ? 'published' : 'draft' ?>"><?= e($l['action']) ?></span> <?= e($l['email'] ?? '—') ?> <span class="muted mono"><?= e($l['ip']) ?> · <?= e(format_date($l['created_at'])) ?></span></li>
        <?php endforeach ?>
      </ul>
    </section>
  </div>
</div>
