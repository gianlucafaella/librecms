<?php
use GF\Core\Csrf;
/** @var array $c @var array $all */
?>
<p class="actions"><a href="/admin/prodotti/categorie">← Categorie prodotto</a> <a href="/negozio/categoria/<?= e($c['slug']) ?>/" target="_blank" rel="noopener">Vedi ↗</a></p>
<form method="post" action="/admin/prodotti/categorie/<?= (int) $c['id'] ?>" class="form">
  <?= Csrf::field() ?>
  <div class="grid">
    <label class="field">Nome <input name="name" value="<?= e($c['name']) ?>" required></label>
    <label class="field">Slug <input name="slug" value="<?= e($c['slug']) ?>" class="mono" pattern="[a-z0-9\-]*"></label>
    <label class="field">Dentro
      <select name="parent_id"><option value="">— nessuna —</option>
        <?php foreach ($all as $o): ?><option value="<?= (int) $o['id'] ?>"<?= (int) $c['parent_id'] === (int) $o['id'] ? ' selected' : '' ?>><?= e($o['name']) ?></option><?php endforeach ?>
      </select></label>
    <label class="field">Ordine <input name="sort" type="number" value="<?= (int) $c['sort'] ?>"></label>
  </div>
  <label class="field">Descrizione <textarea name="description" data-editor rows="5"><?= e((string) $c['description']) ?></textarea></label>
  <p><button class="btn btn-primary">Salva</button></p>
</form>
<form method="post" action="/admin/prodotti/categorie/<?= (int) $c['id'] ?>" data-confirm="Eliminare la categoria <?= e($c['name']) ?>? I prodotti restano.">
  <?= Csrf::field() ?><input type="hidden" name="action" value="delete"><button class="btn btn-danger btn-small">Elimina categoria</button>
</form>
