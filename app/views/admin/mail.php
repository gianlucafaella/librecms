<?php
use GF\Core\Csrf;
use GF\Mail\Mailer;
use GF\Mail\OAuth;
/** @var array $s @var bool $hasPass @var bool $hasClientSecret @var bool $connected @var string $redirectUri @var string $me */
$v = fn (string $k) => e((string) ($s[$k] ?? ''));
$auth = ($s['smtp_auth'] ?? '') ?: 'password';
$sel = fn (string $k, string $val, string $def = '') => ((string) ($s[$k] ?? '') ?: $def) === $val ? ' selected' : '';
?>
<section class="panel">
  <h2>Invio email</h2>
  <p class="hint">Usate per le notifiche (ad esempio ordini e account). Le password e i segreti sono salvati cifrati e non vengono mai mostrati. Salvare, collegare o scollegare un account richiede di confermare password e codice 2FA.</p>
  <form method="post" action="/admin/email" class="form">
    <?= Csrf::field() ?><input type="hidden" name="action" value="save">
    <label class="field">Modalità di invio
      <select name="mail_transport">
        <option value=""<?= $sel('mail_transport', '') ?>>Disattivato</option>
        <option value="smtp"<?= $sel('mail_transport', 'smtp') ?>>Server SMTP (consigliato)</option>
        <option value="mail"<?= $sel('mail_transport', 'mail') ?>>Funzione mail() del server</option>
      </select></label>
    <div class="grid">
      <label class="field">Indirizzo del mittente <input name="mail_from" type="email" value="<?= $v('mail_from') ?>" placeholder="negozio@tuodominio.it"></label>
      <label class="field">Nome del mittente <input name="mail_from_name" value="<?= $v('mail_from_name') ?>" placeholder="<?= $v('site_name') ?>"></label>
    </div>

    <fieldset class="repeat"><legend>Server SMTP</legend>
      <label class="field">Autenticazione
        <select name="smtp_auth"><?php foreach (Mailer::AUTH as $k => $l): ?><option value="<?= $k ?>"<?= $sel('smtp_auth', $k, 'password') ?>><?= e($l) ?></option><?php endforeach ?></select></label>
      <div class="grid">
        <label class="field">Server <input name="smtp_host" value="<?= $v('smtp_host') ?>" placeholder="<?= e(OAuth::PROVIDERS[$auth]['host'] ?? 'smtp.tuoprovider.it') ?>"></label>
        <label class="field">Porta <input name="smtp_port" inputmode="numeric" value="<?= $v('smtp_port') ?>" placeholder="<?= (int) (OAuth::PROVIDERS[$auth]['port'] ?? 587) ?>"></label>
        <label class="field">Cifratura
          <select name="smtp_secure"><?php foreach (Mailer::SECURE as $k => $l): ?><option value="<?= $k ?>"<?= $sel('smtp_secure', $k, OAuth::PROVIDERS[$auth]['secure'] ?? 'tls') ?>><?= e($l) ?></option><?php endforeach ?></select></label>
      </div>
      <p class="hint">Con Microsoft 365 o Gmail puoi lasciare vuoti server e porta: vengono usati quelli del provider.</p>
      <div class="grid">
        <label class="field">Nome utente <input name="smtp_user" autocomplete="off" value="<?= $v('smtp_user') ?>"></label>
        <label class="field">Password <input name="smtp_pass" type="password" autocomplete="new-password" placeholder="<?= $hasPass ? '•••••• salvata' : 'non impostata' ?>"></label>
      </div>
      <?php if ($hasPass): ?><label class="check"><input type="checkbox" name="clear_smtp_pass" value="1"> Rimuovi la password salvata</label><?php endif ?>
    </fieldset>

    <fieldset class="repeat"><legend>OAuth: Microsoft 365 e Gmail</legend>
      <p class="hint">Registra un’app nel portale del provider (Microsoft Entra ID → Registrazioni app, oppure Google Cloud → Credenziali → ID client OAuth «Applicazione web») e indica come URI di reindirizzamento:<br><code><?= e($redirectUri) ?></code><br>Permessi: Microsoft <code>SMTP.Send</code> e <code>offline_access</code>; Google <code>https://mail.google.com/</code>.</p>
      <div class="grid">
        <label class="field">Client ID <input name="oauth_client_id" autocomplete="off" value="<?= $v('oauth_client_id') ?>"></label>
        <label class="field">Client secret <input name="oauth_client_secret" type="password" autocomplete="new-password" placeholder="<?= $hasClientSecret ? '•••••• salvato' : 'non impostato' ?>"></label>
        <label class="field">Tenant Microsoft <input name="oauth_tenant" value="<?= $v('oauth_tenant') ?>" placeholder="common"></label>
      </div>
      <?php if ($hasClientSecret): ?><label class="check"><input type="checkbox" name="clear_oauth_client_secret" value="1"> Rimuovi il client secret salvato</label><?php endif ?>
    </fieldset>
    <p class="hint">Lascia vuoti i campi password e secret per mantenere i valori salvati.</p>
    <p><button class="btn btn-primary">Salva impostazioni</button></p>
  </form>

  <?php if (isset(OAuth::PROVIDERS[$auth])): ?>
  <h3><?= e(OAuth::PROVIDERS[$auth]['label']) ?></h3>
  <p><?php if ($connected): ?><span class="badge published">Collegato</span> <?= $v('oauth_user') ?><?php else: ?><span class="badge draft">Non collegato</span><?php endif ?></p>
  <div class="actions">
    <form method="post" action="/admin/email"><?= Csrf::field() ?><input type="hidden" name="action" value="connect"><input type="hidden" name="provider" value="<?= e($auth) ?>"><button class="btn btn-small"><?= $connected ? 'Ricollega account' : 'Collega account' ?></button></form>
    <?php if ($connected): ?><form method="post" action="/admin/email"><?= Csrf::field() ?><input type="hidden" name="action" value="disconnect"><button class="btn btn-small">Scollega</button></form><?php endif ?>
  </div>
  <?php endif ?>

  <h3>Prova</h3>
  <form method="post" action="/admin/email" class="actions"><?= Csrf::field() ?><input type="hidden" name="action" value="test"><button class="btn btn-small">Invia un messaggio di prova a <?= e($me) ?></button></form>
</section>
