<?php
use GF\Core\Csrf;
use GF\Modules\Collaborations;
/** @var array $c */
?>
<p class="actions"><a href="/admin/collaborazioni">← Collaborazioni</a></p>
<section class="panel">
  <p><strong><?= e($c['name']) ?></strong> · <a href="mailto:<?= e($c['email']) ?>"><?= e($c['email']) ?></a><br>
    <span class="small muted">Ricevuta il <?= e(date('d/m/Y H:i', strtotime($c['created_at']))) ?> · consenso privacy il <?= e(date('d/m/Y H:i', strtotime($c['consent_at']))) ?></span></p>
  <h2>Presentazione</h2>
  <p class="prewrap"><?= nl2br(e($c['presentation'])) ?></p>
  <h2>Progetto</h2>
  <p class="prewrap"><?= nl2br(e($c['project'])) ?></p>
</section>
<form method="post" action="/admin/collaborazioni/<?= (int) $c['id'] ?>" class="panel form">
  <?= Csrf::field() ?>
  <label class="field">Stato <select name="status"><?php foreach (Collaborations::STATUSES as $k => $l): ?><option value="<?= $k ?>"<?= $c['status'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></label>
  <label class="field">Note interne <textarea name="notes" rows="5"><?= e((string) $c['admin_notes']) ?></textarea></label>
  <p><button class="btn btn-primary">Salva</button></p>
</form>
<form method="post" action="/admin/collaborazioni/<?= (int) $c['id'] ?>" data-confirm="Eliminare definitivamente questa richiesta? L’operazione non si può annullare.">
  <?= Csrf::field() ?><input type="hidden" name="action" value="delete">
  <button class="btn btn-danger btn-small">Elimina definitivamente</button>
</form>
