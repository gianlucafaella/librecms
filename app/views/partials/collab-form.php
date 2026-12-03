<?php
/** Modulo collaborations: form pubblico (pagina /collabora/). @var array $form ['values' => …, 'errors' => […]] */
use GF\Modules\Collaborations;
$v = fn (string $k) => e(is_string($form['values'][$k] ?? null) ? $form['values'][$k] : '');
$errors = $form['errors'] ?? [];
?>
<section class="donate collab" id="collabora" aria-labelledby="collab-title">
  <h2 id="collab-title">Proponi una collaborazione</h2>
  <?php if (isset($_GET['inviata']) && !$errors): ?>
  <p class="collab-ok" role="status">Grazie, abbiamo ricevuto la tua proposta. Ti risponderemo all’indirizzo email indicato.</p>
  <?php endif ?>
  <?php if ($errors): ?>
  <div class="donate-error" role="alert"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach ?></ul></div>
  <?php endif ?>
  <form method="post" action="/collabora/invia" class="collab-form">
    <input type="hidden" name="_t" value="<?= e(Collaborations::token()) ?>">
    <label>Nome e cognome <input name="name" required maxlength="<?= Collaborations::LIMITS['name'] ?>" autocomplete="name" value="<?= $v('name') ?>"></label>
    <label>Email <input name="email" type="email" required maxlength="<?= Collaborations::LIMITS['email'] ?>" autocomplete="email" value="<?= $v('email') ?>"></label>
    <label>Presentati <textarea name="presentation" rows="4" required minlength="20" maxlength="<?= Collaborations::LIMITS['presentation'] ?>"><?= $v('presentation') ?></textarea></label>
    <label>Descrivi il progetto <textarea name="project" rows="7" required minlength="20" maxlength="<?= Collaborations::LIMITS['project'] ?>"><?= $v('project') ?></textarea></label>
    <p class="hp" aria-hidden="true"><label>Non compilare <input name="website" tabindex="-1" autocomplete="off"></label></p>
    <label class="donate-check"><input type="checkbox" name="privacy" value="1" required<?= !empty($form['values']['privacy']) ? ' checked' : '' ?>>
      <span>Ho letto l’<a href="/privacy-policy/" target="_blank" rel="noopener">informativa privacy</a> e acconsento al trattamento dei dati per valutare la proposta.
      I dati sono visibili solo agli amministratori e vengono cancellati dopo <?= Collaborations::retentionDays() ?> giorni.</span></label>
    <button type="submit" class="btn-pdf donate-submit">Invia la proposta</button>
  </form>
</section>
