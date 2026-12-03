<?php use GF\Core\Csrf; /** @var ?string $error */ ?>
<?php if ($error): ?><div class="alert error" role="alert"><?= e($error) ?></div><?php endif ?>
<p class="muted">Inserisci il codice a 6 cifre dell’app Authenticator. Se non hai il telefono, usa uno dei codici di recupero (formato XXXXXX-XXXXXX).</p>
<form method="post" class="form">
  <?= Csrf::field() ?>
  <label>Codice <input name="code" required autofocus autocomplete="one-time-code" inputmode="text" maxlength="13" spellcheck="false"></label>
  <button class="btn btn-primary">Accedi <span aria-hidden="true">→</span></button>
</form>
<p><a class="small" href="/admin/login">← Torna al login</a></p>
