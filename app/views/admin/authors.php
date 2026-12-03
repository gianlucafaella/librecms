<?php
use GF\Core\Csrf;
/** Modulo authors: elenco profili. @var array $rows */
?>
<?php if (!$rows): ?><p class="muted">Nessun profilo autore.</p><?php else: ?>
<table class="table">
  <thead><tr><th>Autore</th><th>Account CMS</th><th>Pagina pubblica</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $a): ?>
    <tr>
      <td><a href="/admin/autori/<?= (int) $a['id'] ?>"><strong><?= e($a['name']) ?></strong></a></td>
      <td class="small"><?= $a['user_email'] ? e($a['user_email']) : '<span class="muted">Nessuno (solo profilo)</span>' ?></td>
      <td class="small mono"><a href="/autori/<?= e($a['slug']) ?>/" target="_blank" rel="noopener">/autori/<?= e($a['slug']) ?>/ ↗</a></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
<?php endif ?>
<section class="panel narrow">
  <h2>Nuovo profilo autore</h2>
  <p class="small muted">Per firmare contenuti non serve un account: crea l’account in Utenti (ruolo Autore) solo se la persona deve scrivere nel CMS.</p>
  <form method="post" action="/admin/autori" class="form">
    <?= Csrf::field() ?>
    <label>Nome e cognome <input name="name" required maxlength="190"></label>
    <label>Biografia <textarea name="bio" rows="4"></textarea></label>
    <button class="btn btn-primary">Crea profilo</button>
  </form>
</section>
