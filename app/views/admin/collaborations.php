<?php
use GF\Core\Csrf;
use GF\Modules\Collaborations;
/** @var array $rows @var string $status @var string $q @var int $retention @var int $purged @var array $counts */
$qs = http_build_query(array_filter(['stato' => $status, 'q' => $q]));
?>
<?php if ($purged): ?><div class="alert ok" role="status">Eliminate automaticamente <?= $purged ?> richieste più vecchie di <?= $retention ?> giorni.</div><?php endif ?>
<form method="get" action="/admin/collaborazioni" class="actions">
  <label class="field">Stato <select name="stato"><option value="">Attive (non archiviate)</option>
    <?php foreach (Collaborations::STATUSES as $k => $l): ?><option value="<?= $k ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($l) ?> (<?= (int) ($counts[$k] ?? 0) ?>)</option><?php endforeach ?></select></label>
  <label class="field">Cerca <input name="q" value="<?= e((string) $q) ?>" placeholder="nome, email, progetto"></label>
  <button class="btn btn-small">Filtra</button>
  <a class="btn btn-small" href="/admin/collaborazioni/esporta<?= $qs ? '?' . e($qs) : '' ?>">Esporta CSV</a>
</form>
<?php if (!$rows): ?><p class="muted">Nessuna richiesta.</p><?php else: ?>
<table class="table">
  <thead><tr><th>Data</th><th>Proponente</th><th>Progetto</th><th>Stato</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td class="small"><?= e(date('d/m/Y', strtotime($r['created_at']))) ?></td>
      <td><a href="/admin/collaborazioni/<?= (int) $r['id'] ?>"><strong><?= e($r['name']) ?></strong></a><br><span class="small muted"><?= e($r['email']) ?></span></td>
      <td class="small"><?= e(mb_strimwidth((string) $r['preview'], 0, 140, '…')) ?></td>
      <td><span class="badge <?= $r['status'] === 'new' ? 'published' : 'draft' ?>"><?= e(Collaborations::STATUSES[$r['status']] ?? $r['status']) ?></span></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
<?php endif ?>
<section class="panel">
  <h2>Conservazione dei dati</h2>
  <form method="post" action="/admin/collaborazioni" class="actions">
    <?= Csrf::field() ?>
    <label class="field">Elimina le richieste dopo (giorni) <input name="retention" type="number" min="30" max="3650" value="<?= $retention ?>"></label>
    <button class="btn btn-small">Salva</button>
  </form>
  <p class="hint">Il periodo è indicato anche nel form pubblico. L’eliminazione avviene all’apertura di questa pagina. L’esportazione CSV richiede di confermare password e codice 2FA.</p>
</section>
