<?php /** @var array $rows */ $labels = ['ok' => 'Superato', 'fail' => 'Non superato', 'warn' => 'Opzionale']; ?>
<table class="checks">
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr class="is-<?= e($r['status']) ?>">
      <td><span class="badge"><?= e($labels[$r['status']]) ?></span></td>
      <th scope="row"><?= e($r['label']) ?><?php if (!empty($r['group'])): ?> <small class="mono muted"><?= e($r['group']) ?></small><?php endif ?></th>
      <td class="muted"><?= e($r['detail']) ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
