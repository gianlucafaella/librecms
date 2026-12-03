<?php
use GF\Core\Csrf;
/** @var int $codesLeft @var bool $mustChange @var array $sessions @var array $tokens @var ?string $newToken */
?>
<?php if ($mustChange): ?>
<div class="alert error" role="alert">Stai usando una password temporanea: impostane una nuova per continuare.</div>
<?php endif ?>
<div class="cols">
  <section class="panel">
    <h2>Password</h2>
    <form method="post" action="/admin/security/password" class="form">
      <?= Csrf::field() ?>
      <label>Password attuale <input type="password" name="current" required autocomplete="current-password"></label>
      <label>Nuova password <input type="password" name="password" required minlength="12" autocomplete="new-password"><span class="hint">Almeno 12 caratteri; non deve contenere la tua email.</span></label>
      <label>Ripeti la nuova password <input type="password" name="password2" required minlength="12" autocomplete="new-password"></label>
      <button class="btn btn-primary">Aggiorna password</button>
    </form>
  </section>
  <?php if (!$mustChange): ?>
  <div class="stack">
    <section class="panel">
      <h2>Codici di recupero</h2>
      <p>Codici non ancora usati: <strong><?= $codesLeft ?></strong> su 10.</p>
      <form method="post" action="/admin/security/codici/rigenera" data-confirm="Generare nuovi codici? Quelli attuali smetteranno di funzionare.">
        <?= Csrf::field() ?><button class="btn">Genera nuovi codici</button>
      </form>
    </section>
    <section class="panel danger-zone">
      <h2>App Authenticator</h2>
      <p class="small muted">Hai cambiato telefono? Reimposta la 2FA: verrai disconnesso e al prossimo accesso configurerai un nuovo QR code.</p>
      <form method="post" action="/admin/security/2fa/reset" data-confirm="Reimpostare la 2FA? Verrai disconnesso.">
        <?= Csrf::field() ?><button class="btn btn-danger">Reimposta 2FA</button>
      </form>
    </section>
    <section class="panel" id="token">
      <h2>Token API (Claude Code)</h2>
      <?php if ($newToken): ?>
      <div class="alert ok" role="status">
        <p>Copia ora il token: <strong>non verrà più mostrato</strong>. Salvalo come variabile d’ambiente <span class="mono">GF_API_TOKEN</span> sul tuo PC, mai nel repository.</p>
        <p class="secret"><?= e($newToken) ?></p>
      </div>
      <?php endif ?>
      <?php if ($tokens): ?>
      <ul class="plain small">
        <?php foreach ($tokens as $t): $expired = $t['expires_at'] && strtotime($t['expires_at']) < time(); ?>
        <li class="rev">
          <span><strong><?= e($t['name']) ?></strong> <span class="mono muted"><?= e($t['scopes']) ?></span><br>
            <span class="muted">Usato: <?= $t['last_used_at'] ? e(date('d/m/Y H:i', strtotime($t['last_used_at']))) : 'mai' ?> · <?= $t['expires_at'] ? ($expired ? 'scaduto' : 'scade il ' . e(date('d/m/Y', strtotime($t['expires_at'])))) : 'senza scadenza' ?></span></span>
          <form method="post" action="/admin/security/token/<?= (int) $t['id'] ?>/revoca" data-confirm="Revocare il token “<?= e($t['name']) ?>”? Smetterà subito di funzionare.">
            <?= Csrf::field() ?><button class="linkish small danger">Revoca</button>
          </form>
        </li>
        <?php endforeach ?>
      </ul>
      <?php endif ?>
      <form method="post" action="/admin/security/token" class="form">
        <?= Csrf::field() ?>
        <label>Nome <input name="name" required maxlength="100" placeholder="es. Claude Code – PC studio"></label>
        <fieldset class="repeat"><legend>Permessi</legend>
          <?php foreach (\GF\Services\ApiTokens::SCOPES as $scope => $label): ?>
          <label class="check"><input type="checkbox" name="scopes[]" value="<?= e($scope) ?>"<?= $scope === 'content:read' ? ' checked disabled' : '' ?>> <?= e($label) ?> <span class="mono muted"><?= e($scope) ?></span></label>
          <?php endforeach ?>
        </fieldset>
        <label>Scadenza
          <select name="days"><option value="90">90 giorni</option><option value="30">30 giorni</option><option value="365">1 anno</option><option value="0">Nessuna</option></select>
        </label>
        <button class="btn">Crea token</button>
      </form>
    </section>
    <section class="panel">
      <h2>Attività recente del tuo account</h2>
      <ul class="plain small">
        <?php foreach ($sessions as $s): ?>
        <li><span class="badge <?= $s['action'] === 'login.success' ? 'published' : 'draft' ?>"><?= e($s['action']) ?></span> <span class="mono muted"><?= e($s['ip']) ?> · <?= e(date('d/m/Y H:i', strtotime($s['created_at']))) ?></span></li>
        <?php endforeach ?>
      </ul>
    </section>
  </div>
  <?php endif ?>
</div>
