<?php use GF\Core\Csrf; /** @var ?array $admin @var ?string $uri */ ?>
<?php if (!$admin): ?>
<p class="lead">Crea l’account amministratore. Password di almeno 12 caratteri con tre tipi di caratteri diversi.</p>
<form method="post" class="form grid2">
  <?= Csrf::field() ?><input type="hidden" name="phase" value="account">
  <label>Nome <input name="name" required autocomplete="name"></label>
  <label>Email di accesso <input name="email" type="email" required autocomplete="username"></label>
  <label>Password <input name="password" type="password" required minlength="12" autocomplete="new-password"></label>
  <label>Ripeti password <input name="password2" type="password" required minlength="12" autocomplete="new-password"></label>
  <div class="full form-actions"><button class="btn btn-primary">Prosegui con la 2FA <span aria-hidden="true">→</span></button></div>
</form>

<?php elseif (empty($admin['done'])): ?>
<p class="lead">La verifica in due passaggi è <strong>obbligatoria</strong>. Aggiungi l’account alla tua app Authenticator, poi inserisci il codice a 6 cifre per confermare.</p>
<div class="totp-box">
  <div class="qr" data-qr="<?= e($uri) ?>" aria-hidden="true"></div>
  <div>
    <p class="mono muted">Chiave segreta (inserimento manuale)</p>
    <p class="secret"><?= e(trim(chunk_split($admin['secret'], 4, ' '))) ?></p>
    <p class="muted">Basato sul tempo · 6 cifre · 30 secondi</p>
    <p><a href="<?= e($uri) ?>">Apri nell’app Authenticator (da smartphone)</a></p>
  </div>
</div>
<form method="post" class="form">
  <?= Csrf::field() ?><input type="hidden" name="phase" value="totp">
  <label>Codice a 6 cifre <input name="code" inputmode="numeric" pattern="[0-9 ]{6,7}" autocomplete="one-time-code" required autofocus></label>
  <button class="btn btn-primary">Verifica e attiva <span aria-hidden="true">→</span></button>
</form>

<?php else: ?>
<p class="lead">2FA attivata per <strong><?= e($admin['email']) ?></strong>. Questi sono i tuoi <strong>codici di recupero monouso</strong>: salvali in un luogo sicuro (password manager). Non verranno più mostrati.</p>
<?php if (!empty($admin['codes'])): ?>
<ol class="codes mono"><?php foreach ($admin['codes'] as $c): ?><li><?= e($c) ?></li><?php endforeach ?></ol>
<?php endif ?>
<form method="post" class="form">
  <?= Csrf::field() ?><input type="hidden" name="phase" value="codes">
  <label class="check"><input type="checkbox" name="saved" value="1" required> Ho salvato i codici di recupero</label>
  <button class="btn btn-primary">Prosegui <span aria-hidden="true">→</span></button>
</form>
<?php endif ?>
