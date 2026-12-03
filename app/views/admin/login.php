<?php use GF\Core\Csrf; /** @var ?string $error @var string $email */ ?>
<?php if ($error): ?><div class="alert error" role="alert"><?= e($error) ?></div><?php endif ?>
<form method="post" class="form">
  <?= Csrf::field() ?>
  <label>Email <input type="email" name="email" value="<?= e($email) ?>" required autofocus autocomplete="username"></label>
  <label>Password <input type="password" name="password" required autocomplete="current-password"></label>
  <button class="btn btn-primary">Continua <span aria-hidden="true">→</span></button>
</form>
<p class="muted small">Accesso protetto da verifica in due passaggi.</p>
