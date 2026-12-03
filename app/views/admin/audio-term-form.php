<?php
use GF\Core\Csrf;
/** @var array $t @var array $row @var array $media */
?>
<p><a href="/admin/<?= e($t['admin']) ?>">← <?= e($t['plural']) ?></a></p>
<form method="post" action="/admin/<?= e($t['admin']) ?>/<?= (int) $row['id'] ?>" class="panel">
  <?= Csrf::field() ?>
  <label class="field">Nome <input name="name" value="<?= e($row['name']) ?>" required maxlength="190"></label>
  <label class="field">Indirizzo <input name="slug" value="<?= e($row['slug']) ?>" class="mono" maxlength="180"></label>
  <label class="field">Descrizione <textarea name="description" rows="5" maxlength="5000"><?= e((string) $row['description']) ?></textarea></label>
  <label class="field">Immagine (quadrata, almeno 600 px)
    <select name="cover_media_id" data-cover-select>
      <option value="0">— Nessuna —</option>
      <?php foreach ($media as $m): ?>
      <option value="<?= (int) $m['id'] ?>" data-src="/media/<?= e($m['path']) ?>"<?= (int) $row['cover_media_id'] === (int) $m['id'] ? ' selected' : '' ?>><?= e(basename($m['path'])) ?></option>
      <?php endforeach ?>
    </select>
  </label>
  <img class="cover-preview" alt="" data-cover-preview hidden>
  <p class="small"><a href="/admin/media" target="_blank" rel="noopener">Carica nuovi media ↗</a></p>
  <div class="actions"><button class="btn btn-primary">Salva</button> <a class="btn btn-ghost" href="/<?= e($t['base']) ?>/<?= e($row['slug']) ?>/" target="_blank" rel="noopener">Vedi ↗</a></div>
</form>
<form method="post" action="/admin/<?= e($t['admin']) ?>/<?= (int) $row['id'] ?>" class="actions" data-confirm="Eliminare «<?= e($row['name']) ?>»? I contenuti collegati restano pubblicati.">
  <?= Csrf::field() ?><input type="hidden" name="action" value="delete"><button class="btn btn-small btn-danger">Elimina</button>
</form>
