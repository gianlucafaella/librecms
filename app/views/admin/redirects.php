<?php
use GF\Core\Csrf;
/** @var array $rows */
?>
<section class="panel">
  <h2>Nuova regola</h2>
  <form method="post" action="/admin/redirect" class="grid">
    <?= Csrf::field() ?>
    <label class="field">Origine <input name="source" required placeholder="/vecchio-percorso/" class="mono"></label>
    <label class="field">Destinazione <input name="target" placeholder="/nuovo-percorso/ o https://…" class="mono"></label>
    <label class="field">Tipo
      <select name="code"><option value="301">301 permanente</option><option value="302">302 temporaneo</option><option value="410">410 rimosso</option></select>
    </label>
    <div class="field"><button class="btn btn-primary">Salva regola</button></div>
  </form>
  <p class="hint">Le regole vengono create automaticamente quando cambi lo slug di un contenuto pubblicato (301) o lo elimini (410).</p>
</section>
<table class="table">
  <thead><tr><th>Origine</th><th>Destinazione</th><th>Codice</th><th><span class="sr-only">Azioni</span></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td class="mono small"><?= e($r['source']) ?></td>
      <td class="mono small"><?= e((string) ($r['target'] ?? '—')) ?></td>
      <td><span class="badge"><?= (int) $r['code'] ?></span></td>
      <td class="row-actions">
        <form method="post" action="/admin/redirect" data-confirm="Eliminare la regola per <?= e($r['source']) ?>?">
          <?= Csrf::field() ?><input type="hidden" name="delete" value="<?= (int) $r['id'] ?>"><button class="linkish small danger">Elimina</button>
        </form>
      </td>
    </tr>
  <?php endforeach ?>
  <?php if (!$rows): ?><tr><td colspan="4" class="muted">Nessuna regola.</td></tr><?php endif ?>
  </tbody>
</table>
