<?php use GF\Core\Csrf; use GF\Core\View; /** @var array $db @var ?array $inspect */ ?>
<p class="lead">Inserisci le credenziali del database creato dal pannello dell’hosting. L’installer non crea il database: verifica connessione, versione del server e privilegi.</p>
<form method="post" class="form grid2">
  <?= Csrf::field() ?>
  <label>Host <input name="host" value="<?= e($db['host']) ?>" required></label>
  <label>Porta <input name="port" type="number" value="<?= (int) $db['port'] ?>" required></label>
  <label>Nome database <input name="name" value="<?= e($db['name']) ?>" required></label>
  <label>Utente <input name="user" value="<?= e($db['user']) ?>" required autocomplete="off"></label>
  <label class="full">Password <input name="pass" type="password" autocomplete="new-password"<?= isset($db['pass']) ? ' placeholder="(invariata)"' : '' ?>></label>
  <div class="full form-actions">
    <button class="btn btn-ghost" name="test" value="1">Verifica connessione</button>
    <?php if ($inspect && $inspect['ok']): ?><button class="btn btn-primary" name="continue" value="1">Prosegui <span aria-hidden="true">→</span></button><?php endif ?>
  </div>
</form>
<?php if ($inspect): ?>
  <h2 class="h-small">Server rilevato: <?= e($inspect['server'] . ' ' . $inspect['version']) ?></h2>
  <?= View::partial('partials/checks', ['rows' => array_map(fn ($c) => ['group' => $c[0], 'label' => $c[1], 'status' => $c[2], 'detail' => $c[3]], $inspect['checks'])]) ?>
<?php endif ?>
