<?php use GF\Core\Csrf; /** @var ?string $error @var string $next */ ?>
<div class="panel narrow">
  <p class="muted">Per questa operazione serve una nuova verifica: inserisci password e codice 2FA. Resterà valida per 5 minuti.</p>
  <?php if ($error): ?><div class="alert error" role="alert"><?= e($error) ?></div><?php endif ?>
  <form method="post" class="form">
    <?= Csrf::field() ?>
    <label>Password <input type="password" name="password" required autofocus autocomplete="current-password"></label>
    <label>Codice 2FA o di recupero <input name="code" required autocomplete="one-time-code" maxlength="13"></label>
    <button class="btn btn-primary">Conferma <span aria-hidden="true">→</span></button>
  </form>
</div>
