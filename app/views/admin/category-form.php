<?php
use GF\Core\Csrf;
/** @var array $c @var array $parents */
?>
<p><a href="/admin/categorie">← Tutte le categorie</a></p>
<form method="post" action="/admin/categorie/<?= (int) $c['id'] ?>" class="panel">
  <?= Csrf::field() ?>
  <label class="field">Nome <input name="name" value="<?= e($c['name']) ?>" required maxlength="190"></label>
  <label class="field">Indirizzo <input name="slug" value="<?= e($c['slug']) ?>" class="mono" maxlength="180"></label>
  <p class="hint">Pubblico in <code>/category/<?= e($c['slug']) ?>/</code>. Se lo cambi, aggiorna anche il menu.</p>
  <label class="field">Dentro la categoria
    <select name="parent_id">
      <option value="">— nessuna (categoria principale) —</option>
      <?php foreach ($parents as $p): ?><option value="<?= (int) $p['id'] ?>"<?= (int) $c['parent_id'] === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach ?>
    </select>
  </label>
  <div class="actions"><button class="btn btn-primary">Salva</button></div>
</form>
<form method="post" action="/admin/categorie/<?= (int) $c['id'] ?>" class="actions" data-confirm="Eliminare la categoria «<?= e($c['name']) ?>»? Gli articoli restano pubblicati, perdono solo il collegamento.">
  <?= Csrf::field() ?><input type="hidden" name="action" value="delete"><button class="btn btn-small btn-danger">Elimina categoria</button>
</form>
