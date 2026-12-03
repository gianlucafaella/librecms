<?php
use GF\Core\Auth;
use GF\Controllers\Admin\UsersController;
use GF\Core\Csrf;
$roles = UsersController::roles();
/** @var array $rows @var ?array $temp */
$act = function (int $id, string $action, string $label, string $confirm = '', string $class = '') {
    return '<form method="post" action="/admin/utenti/' . $id . '"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>'
        . Csrf::field() . '<input type="hidden" name="action" value="' . e($action) . '"><button class="linkish small ' . e($class) . '">' . e($label) . '</button></form>';
};
?>
<?php if ($temp): ?>
<div class="alert ok" role="status">
  <p>Password temporanea per <strong><?= e($temp[0]) ?></strong> (mostrata una sola volta, comunicala in modo sicuro):</p>
  <p class="secret"><?= e($temp[1]) ?></p>
  <p class="small">Al primo accesso l’utente dovrà configurare la 2FA e cambiare la password.</p>
</div>
<?php endif ?>
<table class="table">
  <thead><tr><th>Utente</th><th>Ruolo</th><th>Stato</th><th>2FA</th><th>Ultimo accesso</th><th><span class="sr-only">Azioni</span></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $u): $id = (int) $u['id']; $self = $id === Auth::id(); ?>
    <tr>
      <td><strong><?= e($u['display_name']) ?></strong><?= $self ? ' <span class="badge">Tu</span>' : '' ?><br><span class="small muted"><?= e($u['email']) ?></span></td>
      <td><?= e($roles[$u['role']] ?? $u['role']) ?></td>
      <td><span class="badge <?= $u['status'] === 'active' ? 'published' : 'draft' ?>"><?= $u['status'] === 'active' ? 'Attivo' : 'Disattivato' ?></span></td>
      <td><?= $u['totp_enabled'] ? 'Attiva' : '<span class="muted">Da configurare</span>' ?></td>
      <td class="small"><?= $u['last_login_at'] ? e(date('d/m/Y H:i', strtotime($u['last_login_at']))) : '—' ?></td>
      <td class="row-actions">
        <?php if (!$self): ?>
        <?= $act($id, 'toggle', $u['status'] === 'active' ? 'Disattiva' : 'Riattiva') ?>
        <form method="post" action="/admin/utenti/<?= $id ?>" class="inline"><?= Csrf::field() ?><input type="hidden" name="action" value="role">
          <label class="sr-only" for="role-<?= $id ?>">Ruolo</label>
          <select id="role-<?= $id ?>" name="role"><?php foreach ($roles as $k => $label): ?><option value="<?= e($k) ?>"<?= $u['role'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select>
          <button class="linkish small">Cambia ruolo</button></form>
        <?= $act($id, 'reset2fa', 'Reimposta 2FA', 'Reimpostare la 2FA di ' . $u['email'] . '? Dovrà riconfigurarla al prossimo accesso.') ?>
        <?= $act($id, 'delete', 'Elimina', 'Eliminare definitivamente ' . $u['email'] . '?', 'danger') ?>
        <?php endif ?>
      </td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
<section class="panel narrow">
  <h2>Nuovo utente</h2>
  <form method="post" action="/admin/utenti" class="form">
    <?= Csrf::field() ?>
    <label>Nome <input name="name" required></label>
    <label>Email <input type="email" name="email" required></label>
    <label>Ruolo <select name="role"><option value="editor">Editor (contenuti, pagine e media; pubblica)</option><?php if (isset($roles['author'])): ?><option value="author">Autore (solo i propri articoli, li invia in revisione)</option><?php endif ?><option value="admin">Amministratore</option></select></label>
    <button class="btn btn-primary">Crea utente</button>
  </form>
</section>
