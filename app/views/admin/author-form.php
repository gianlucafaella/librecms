<?php
use GF\Core\Csrf;
/** Modulo authors: modifica profilo. @var array $a @var int $count */
$id = (int) $a['id'];
?>
<p class="actions"><a href="/admin/autori">← Autori</a> <a href="/autori/<?= e($a['slug']) ?>/" target="_blank" rel="noopener">Pagina pubblica ↗</a></p>
<form method="post" action="/admin/autori/<?= $id ?>" class="panel narrow form">
  <?= Csrf::field() ?>
  <label>Nome e cognome <input name="name" value="<?= e($a['name']) ?>" required maxlength="190"></label>
  <label>Slug <input name="slug" value="<?= e($a['slug']) ?>" class="mono" pattern="[a-z0-9\-]*"><span class="hint">Cambiandolo, il vecchio indirizzo viene reindirizzato (301).</span></label>
  <label>Biografia <textarea name="bio" data-editor rows="8"><?= e((string) $a['bio']) ?></textarea></label>
  <p class="small muted"><?= $a['user_id'] ? 'Collegato a un account del CMS.' : 'Profilo senza account nel CMS.' ?> Firma <?= $count ?> contenut<?= $count === 1 ? 'o' : 'i' ?>.</p>
  <button class="btn btn-primary">Salva</button>
</form>
<section class="panel narrow danger-zone">
  <h2>Elimina</h2>
  <form method="post" action="/admin/autori/<?= $id ?>" data-confirm="Eliminare il profilo di <?= e($a['name']) ?>? I contenuti restano, senza questo autore.">
    <?= Csrf::field() ?><input type="hidden" name="action" value="delete"><button class="btn btn-danger">Elimina profilo</button>
  </form>
</section>
