<?php
use GF\Core\Csrf;
/** @var array $s @var array $categories @var array $images @var array $entries @var array $linked */
?>
<p class="actions"><a href="/admin/sostenitori">← Sostenitori</a><?php if ($s['visible']): ?> <a href="/sostenitori/<?= e($s['slug']) ?>/" target="_blank" rel="noopener">Vedi la pagina ↗</a><?php endif ?></p>
<form method="post" action="/admin/sostenitori/<?= (int) $s['id'] ?>" class="form">
  <?= Csrf::field() ?>
  <div class="grid">
    <label class="field">Nome <input name="name" value="<?= e($s['name']) ?>" required></label>
    <label class="field">Slug <span class="hint mono">/sostenitori/…/</span><input name="slug" value="<?= e($s['slug']) ?>" class="mono" pattern="[a-z0-9\-]*"></label>
    <label class="field">Categoria di attività <input name="category" value="<?= e((string) $s['category']) ?>" list="supporter-categories" placeholder="es. Editoria, Librerie"></label>
    <datalist id="supporter-categories"><?php foreach ($categories as $c): ?><option value="<?= e($c) ?>"><?php endforeach ?></datalist>
    <label class="field">Sito web <input name="website" type="url" value="<?= e((string) $s['website']) ?>" placeholder="https://"></label>
    <label class="field">Logo (dalla libreria Media)
      <select name="logo_media_id"><option value="">— nessuno —</option>
        <?php foreach ($images as $m): ?><option value="<?= (int) $m['id'] ?>"<?= (int) $s['logo_media_id'] === (int) $m['id'] ? ' selected' : '' ?>><?= e($m['title'] ?: basename($m['path'])) ?></option><?php endforeach ?>
      </select></label>
    <label class="field">Ordine <input name="sort" type="number" value="<?= (int) $s['sort'] ?>"></label>
  </div>
  <label class="field">Descrizione <textarea name="description" data-editor rows="8"><?= e((string) $s['description']) ?></textarea></label>
  <label class="field">Contenuti collegati <span class="hint">(Ctrl/Cmd + clic per selezionarne più di uno; mostrano il riquadro «Con il sostegno di»)</span>
    <select name="entries[]" multiple size="8">
      <?php foreach ($entries as $en): ?><option value="<?= (int) $en['id'] ?>"<?= in_array((int) $en['id'], $linked, true) ? ' selected' : '' ?>><?= e($en['title']) ?></option><?php endforeach ?>
    </select></label>
  <label class="check"><input type="checkbox" name="visible" value="1"<?= $s['visible'] ? ' checked' : '' ?>> Visibile sul sito</label>
  <p><button class="btn btn-primary">Salva</button></p>
</form>
<form method="post" action="/admin/sostenitori/<?= (int) $s['id'] ?>" data-confirm="Eliminare la scheda di <?= e($s['name']) ?>?">
  <?= Csrf::field() ?><input type="hidden" name="action" value="delete"><button class="btn btn-danger btn-small">Elimina scheda</button>
</form>
