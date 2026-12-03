<?php
use GF\Core\Csrf;
/** @var array $t @var array $rows */
?>
<form method="post" action="/admin/<?= e($t['admin']) ?>" class="actions">
  <?= Csrf::field() ?>
  <label class="field">Nuova voce (<?= e(mb_strtolower($t['label'])) ?>) <input name="name" required maxlength="190"></label>
  <button class="btn btn-small">Crea</button>
</form>
<p class="hint">Gli <?= $t['type'] === 'song' ? 'brani si collegano agli artisti' : 'episodi si collegano a una serie' ?> dall’editor del contenuto. Pagina pubblica: <code>/<?= e($t['base']) ?>/…/</code>.</p>
<?php if (!$rows): ?><p class="muted">Nessuna voce.</p><?php else: ?>
<table class="table">
  <thead><tr><th>Nome</th><th>Indirizzo</th><th>Pubblicati</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><a href="/admin/<?= e($t['admin']) ?>/<?= (int) $r['id'] ?>"><strong><?= e($r['name']) ?></strong></a></td>
      <td><a class="mono" href="/<?= e($t['base']) ?>/<?= e($r['slug']) ?>/" target="_blank" rel="noopener">/<?= e($t['base']) ?>/<?= e($r['slug']) ?>/ ↗</a></td>
      <td><?= (int) $r['n'] ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
<?php endif ?>
