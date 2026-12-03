<?php
use GF\Core\Csrf;
/** @var array $rows */
$names = array_column($rows, 'name', 'id');
?>
<p class="actions"><a href="/admin/prodotti">← Prodotti</a></p>
<form method="post" action="/admin/prodotti/categorie" class="actions">
  <?= Csrf::field() ?>
  <label class="field">Nuova categoria <input name="name" required></label>
  <label class="field">Dentro
    <select name="parent_id"><option value="">— nessuna —</option><?php foreach ($rows as $r): ?><option value="<?= (int) $r['id'] ?>"><?= e($r['name']) ?></option><?php endforeach ?></select></label>
  <button class="btn btn-small">Crea</button>
</form>
<?php if (!$rows): ?><p class="muted">Nessuna categoria.</p><?php else: ?>
<table class="table">
  <thead><tr><th>Nome</th><th>Dentro</th><th>Prodotti pubblicati</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><a href="/admin/prodotti/categorie/<?= (int) $r['id'] ?>"><strong><?= e($r['name']) ?></strong></a> <span class="hint mono">/negozio/categoria/<?= e($r['slug']) ?>/</span></td>
      <td><?= e((string) ($names[$r['parent_id']] ?? '—')) ?></td>
      <td><?= (int) $r['products'] ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
<?php endif ?>
