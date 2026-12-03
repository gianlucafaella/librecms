<?php use GF\Core\Csrf; /** @var array $rows */ ?>
<form method="post" action="/admin/pagine" class="actions">
  <?= Csrf::field() ?>
  <label class="field">Titolo della nuova pagina <input name="title" maxlength="120" required placeholder="Es. Servizi"></label>
  <button class="btn btn-primary">Nuova pagina</button>
</form>
<table class="table">
  <thead><tr><th>Pagina</th><th>Modello</th><th>Stato</th><th>Menu</th><th>Aggiornata</th><th><span class="sr-only">Azioni</span></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $url = $r['slug'] === 'home' ? '/' : '/' . $r['slug'] . '/'; ?>
    <tr>
      <td><a href="/admin/pagine/<?= (int) $r['id'] ?>"><strong><?= e($r['title']) ?></strong></a><br><span class="mono small muted"><?= e($url) ?></span></td>
      <td class="mono small"><?= e($r['template']) ?></td>
      <td><span class="badge <?= e($r['status']) ?>"><?= $r['status'] === 'published' ? 'Pubblicata' : 'Bozza' ?></span></td>
      <td><?= $r['in_menu'] ? 'Sì' : '—' ?></td>
      <td class="small"><?= e(format_date($r['updated_at'])) ?></td>
      <td class="row-actions"><a href="/admin/pagine/<?= (int) $r['id'] ?>/anteprima" target="_blank" rel="noopener">Anteprima</a></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
