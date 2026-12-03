<?php
use GF\Core\Csrf;
/** @var array $rows */
?>
<form method="post" action="/admin/sostenitori" class="actions">
  <?= Csrf::field() ?>
  <label class="field">Nuovo sostenitore <input name="name" required placeholder="Nome dell’attività o della persona"></label>
  <button class="btn btn-small">Crea scheda</button>
</form>
<p class="hint">Le schede compaiono in <a href="/sostenitori/" target="_blank" rel="noopener">/sostenitori/ ↗</a> solo se rese visibili. Nessun banner né tracciamento: i link ai siti dei sostenitori sono marcati <code>rel="sponsored"</code>.</p>
<?php if (!$rows): ?><p class="muted">Nessun sostenitore.</p><?php else: ?>
<table class="table">
  <thead><tr><th>Nome</th><th>Categoria</th><th>Ordine</th><th>Contenuti</th><th>Stato</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><a href="/admin/sostenitori/<?= (int) $r['id'] ?>"><strong><?= e($r['name']) ?></strong></a></td>
      <td><?= e((string) ($r['category'] ?? '—')) ?></td>
      <td><?= (int) $r['sort'] ?></td>
      <td><?= (int) $r['linked'] ?></td>
      <td><span class="badge <?= $r['visible'] ? 'published' : 'draft' ?>"><?= $r['visible'] ? 'Visibile' : 'Nascosto' ?></span></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
<?php endif ?>
