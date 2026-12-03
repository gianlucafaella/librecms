<?php /** @var string $type @var array $info @var array $rows @var string $q */ ?>
<div class="toolbar">
  <form method="get" class="search" role="search">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cerca per titolo" aria-label="Cerca">
    <button class="btn btn-small">Cerca</button>
  </form>
  <a class="btn btn-primary" href="/admin/contenuti/<?= e($type) ?>/nuovo">+ Nuovo <?= e(mb_strtolower($info['label'])) ?></a>
</div>
<?php if (!$rows): ?>
<p class="muted">Nessun contenuto<?= $q !== '' ? ' per “' . e($q) . '”' : '' ?>.</p>
<?php else: ?>
<table class="table">
  <thead><tr><th class="thumb-col"><span class="sr-only">Copertina</span></th><th>Titolo</th><th>Stato</th><th>Data</th><th><span class="sr-only">Azioni</span></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r):
    $scheduled = $r['status'] === 'published' && strtotime($r['published_at']) > time(); ?>
    <tr>
      <td><?php if ($r['cover']): ?><img class="thumb" src="/media/<?= e($r['cover']) ?>" alt="" loading="lazy"><?php endif ?></td>
      <td><a href="/admin/contenuti/<?= e($type) ?>/<?= (int) $r['id'] ?>"><strong><?= e($r['title']) ?></strong></a><?= $r['featured'] ? ' <span class="badge">In evidenza</span>' : '' ?><br><span class="mono small muted">/<?= e($info['base']) ?>/<?= e($r['slug']) ?>/</span></td>
      <td><span class="badge <?= $scheduled ? 'scheduled' : e($r['status']) ?>"><?= ['draft' => 'Bozza', 'review' => 'In revisione'][$r['status']] ?? ($scheduled ? 'Programmato' : 'Pubblicato') ?></span></td>
      <td class="small"><?= e(format_date($r['published_at'])) ?></td>
      <td class="row-actions">
        <a href="/admin/anteprima/<?= e($type) ?>/<?= (int) $r['id'] ?>" target="_blank" rel="noopener">Anteprima</a>
        <?php if ($r['status'] === 'published' && !$scheduled): ?><a href="/<?= e($info['base']) ?>/<?= e($r['slug']) ?>/" target="_blank" rel="noopener">Vedi ↗</a><?php endif ?>
      </td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
<?php endif ?>
