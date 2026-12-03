<?php /** @var array $rows @var int $page @var bool $more */ ?>
<table class="table">
  <thead><tr><th>Data</th><th>Utente</th><th>Azione</th><th>Dettaglio</th><th>IP</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td class="mono small"><?= e(date('d/m/Y H:i', strtotime($r['created_at']))) ?></td>
      <td><?= e($r['email'] ?? '—') ?></td>
      <td><span class="badge"><?= e($r['action']) ?></span></td>
      <td class="small"><?= e((string) $r['detail']) ?></td>
      <td class="mono small"><?= e($r['ip']) ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
<p class="actions">
  <?php if ($page > 1): ?><a class="btn" href="?pagina=<?= $page - 1 ?>">← Più recenti</a><?php endif ?>
  <?php if ($more): ?><a class="btn" href="?pagina=<?= $page + 1 ?>">Meno recenti →</a><?php endif ?>
</p>
