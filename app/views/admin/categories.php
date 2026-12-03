<?php
use GF\Core\Csrf;
/** @var array $rows */
$parents = array_filter($rows, fn ($r) => $r['depth'] === 0);
?>
<form method="post" action="/admin/categorie" class="actions">
  <?= Csrf::field() ?>
  <label class="field">Nuova categoria <input name="name" required maxlength="190" placeholder="es. Poesia"></label>
  <label class="field">Dentro la categoria
    <select name="parent_id">
      <option value="">— nessuna (categoria principale) —</option>
      <?php foreach ($parents as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach ?>
    </select>
  </label>
  <button class="btn btn-small">Crea categoria</button>
</form>
<p class="hint">Gli articoli si collegano alle categorie dall’editor dell’articolo. L’archivio di una categoria (<code>/category/…/</code>) mostra anche gli articoli delle sue sottocategorie. Per metterle nel menu vai in <a href="/admin/menu">Menu</a>.</p>
<?php if (!$rows): ?><p class="muted">Nessuna categoria.</p><?php else: ?>
<table class="table">
  <thead><tr><th>Nome</th><th>Indirizzo</th><th>Articoli</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= $r['depth'] ? '<span aria-hidden="true">— </span>' : '' ?><a href="/admin/categorie/<?= (int) $r['id'] ?>"><strong><?= e($r['name']) ?></strong></a></td>
      <td><a class="mono" href="/category/<?= e($r['slug']) ?>/" target="_blank" rel="noopener">/category/<?= e($r['slug']) ?>/ ↗</a></td>
      <td><?= (int) $r['n'] ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
<?php endif ?>
