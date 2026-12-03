<?php
use GF\Modules\Orders;
use GF\Modules\Payments;
use GF\Modules\Shop;
/** @var array $rows @var array $counts @var string $status @var string $q @var int $page @var int $pages */
$link = fn (array $p) => '/admin/ordini' . (($qs = http_build_query(array_filter($p + ['stato' => $status, 'q' => $q], fn ($v) => $v !== '' && $v !== 1))) !== '' ? '?' . $qs : '');
$badge = fn (string $s) => in_array($s, ['processing', 'completed', 'shipped'], true) ? 'published' : ($s === 'on-hold' || $s === 'pending' ? 'scheduled' : 'draft');
?>
<p class="actions">
  <a href="/admin/ordini"<?= $status === '' ? ' aria-current="page"' : '' ?>>Tutti (<?= array_sum($counts) ?>)</a>
  <?php foreach (Orders::STATUSES as $k => $v): if (empty($counts[$k])) continue; ?>
    · <a href="<?= e($link(['stato' => $k, 'pagina' => 1])) ?>"<?= $status === $k ? ' aria-current="page"' : '' ?>><?= e($v) ?> (<?= (int) $counts[$k] ?>)</a>
  <?php endforeach ?>
</p>
<form method="get" action="/admin/ordini" class="actions">
  <?php if ($status !== ''): ?><input type="hidden" name="stato" value="<?= e($status) ?>"><?php endif ?>
  <label class="field">Cerca <input name="q" value="<?= e($q) ?>" placeholder="Numero o email"></label>
  <button class="btn btn-small">Cerca</button>
</form>
<?php if (!$rows): ?><p class="muted">Nessun ordine.</p><?php else: ?>
<table class="table">
  <thead><tr><th>Ordine</th><th>Data</th><th>Cliente</th><th>Pagamento</th><th>Totale</th><th>Stato</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $b = json_data($r['billing']) ?: []; ?>
    <tr>
      <td><a href="/admin/ordini/<?= (int) $r['id'] ?>"><strong class="mono"><?= e((string) $r['number']) ?></strong></a></td>
      <td><?= e(date('d/m/Y H:i', strtotime($r['created_at']))) ?></td>
      <td><?= e($b['name'] ?? '') ?><br><span class="hint"><?= e($r['email']) ?></span></td>
      <td><?= e(Payments::METHODS[$r['payment_method'] ?? ''] ?? '—') ?></td>
      <td><?= e(Shop::money((int) $r['total'])) ?></td>
      <td><span class="badge <?= $badge($r['status']) ?>"><?= e(Orders::STATUSES[$r['status']] ?? $r['status']) ?></span></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
<?php if ($pages > 1): ?>
<p class="actions">
  <?php if ($page > 1): ?><a href="<?= e($link(['pagina' => $page - 1])) ?>">← Precedenti</a><?php endif ?>
  <span class="hint">Pagina <?= $page ?> di <?= $pages ?></span>
  <?php if ($page < $pages): ?><a href="<?= e($link(['pagina' => $page + 1])) ?>">Successivi →</a><?php endif ?>
</p>
<?php endif ?>
<?php endif ?>
