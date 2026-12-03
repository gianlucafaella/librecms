<?php
use GF\Core\Csrf;
use GF\Mail\Mailer;
use GF\Modules\OrderMail;
/** Modelli delle email degli ordini. */
?>
<p class="actions"><a href="/admin/negozio">← Negozio</a></p>
<?php if (!Mailer::configured()): ?><p class="alert error" role="alert">Le email non partono finché non completi <a href="/admin/email">Email</a>.</p><?php endif ?>
<p class="hint">Segnaposto: <code>{numero}</code> <code>{nome}</code> <code>{email}</code> <code>{negozio}</code> <code>{totale}</code> <code>{stato}</code> <code>{link}</code>
  <code>{corriere}</code> <code>{tracking}</code> <code>{link_tracking}</code> <code>{link_admin}</code>. In fondo a ogni email vengono aggiunti il riepilogo
  dell’ordine, le coordinate del bonifico, i link di download e il link per seguire l’ordine.</p>
<form method="post" action="/admin/negozio/email" class="form">
  <?= Csrf::field() ?>
  <?php foreach (OrderMail::TEMPLATES as $k => [$label]): [$subject, $body] = OrderMail::template($k); ?>
  <fieldset class="repeat">
    <legend><?= e($label) ?></legend>
    <label class="check"><input type="checkbox" name="mail[<?= e($k) ?>][on]" value="1"<?= OrderMail::enabled($k) ? ' checked' : '' ?>> Invia</label>
    <label class="field">Oggetto <input name="mail[<?= e($k) ?>][subject]" value="<?= e($subject) ?>" maxlength="190"></label>
    <label class="field">Testo <textarea name="mail[<?= e($k) ?>][body]" rows="4" maxlength="5000"><?= e($body) ?></textarea></label>
  </fieldset>
  <?php endforeach ?>
  <p><button class="btn btn-primary">Salva</button></p>
</form>
