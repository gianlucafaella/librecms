<?php use GF\Core\Csrf; /** @var ?string $error @var string $secret @var string $uri */ ?>
<?php if ($error): ?><div class="alert error" role="alert"><?= e($error) ?></div><?php endif ?>
<p class="muted">La verifica in due passaggi è obbligatoria. Inquadra il QR code con l’app Authenticator (o inserisci la chiave), poi conferma con il codice a 6 cifre.</p>
<div class="totp-box">
  <div class="qr" data-qr="<?= e($uri) ?>" aria-hidden="true"></div>
  <div>
    <p class="mono muted">Chiave</p>
    <p class="secret"><?= e(trim(chunk_split($secret, 4, ' '))) ?></p>
  </div>
</div>
<form method="post" class="form">
  <?= Csrf::field() ?>
  <label>Codice a 6 cifre <input name="code" inputmode="numeric" autocomplete="one-time-code" required autofocus></label>
  <button class="btn btn-primary">Attiva e accedi <span aria-hidden="true">→</span></button>
</form>
