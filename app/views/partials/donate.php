<?php
/** Modulo stripe: form di donazione (pagina /sostienici/). Pagamento sulla pagina sicura di Stripe. */
use GF\Modules\Stripe;
$esito = [
    'importo' => 'Indica un importo tra 1 € e 10.000 €.',
    'troppe' => 'Troppi tentativi ravvicinati: riprova tra qualche minuto.',
    'non-attivo' => 'Le donazioni online non sono attive in questo momento.',
    'errore' => 'Non è stato possibile avviare il pagamento. Riprova più tardi.',
][$_GET['esito'] ?? ''] ?? null;
?>
<section class="donate" id="dona" aria-labelledby="dona-title">
  <h2 id="dona-title">Sostieni il progetto</h2>
  <?php if ($esito): ?><p class="donate-error" role="alert"><?= e($esito) ?></p><?php endif ?>
  <?php if (!Stripe::ready()): ?>
  <p>Le donazioni online non sono ancora attive.</p>
  <?php else: ?>
  <form method="post" action="/stripe/dona" class="donate-form">
    <fieldset>
      <legend>Importo</legend>
      <div class="donate-amounts">
        <?php foreach (Stripe::amounts() as $i => $a): ?>
        <label><input type="radio" name="amount" value="<?= $a ?>"<?= $i === 1 ? ' checked' : '' ?>> <span><?= $a ?> €</span></label>
        <?php endforeach ?>
        <label><input type="radio" name="amount" value="altro"> <span>Altro</span></label>
      </div>
      <label class="donate-custom">Altro importo (€) <input name="custom" inputmode="decimal" pattern="[0-9]+([,.][0-9]{1,2})?" placeholder="es. 15"></label>
    </fieldset>
    <?php if (Stripe::recurringEnabled()): ?>
    <fieldset>
      <legend>Frequenza</legend>
      <div class="donate-amounts">
        <label><input type="radio" name="frequency" value="once" checked> <span>Una volta</span></label>
        <label><input type="radio" name="frequency" value="monthly"> <span>Ogni mese</span></label>
      </div>
    </fieldset>
    <?php endif ?>
    <label class="donate-check"><input type="checkbox" name="public" value="1"> Mostra il mio nome tra i sostenitori (lo indicherai nella pagina di pagamento)</label>
    <p class="hp" aria-hidden="true"><label>Non compilare <input name="website" tabindex="-1" autocomplete="off"></label></p>
    <button type="submit" class="btn-pdf donate-submit">Dona con Stripe</button>
    <p class="donate-note">Il pagamento avviene sulla pagina sicura di Stripe (carta, Apple Pay, Google Pay e altri metodi). Questo sito non riceve né conserva i dati della carta.</p>
  </form>
  <?php endif ?>
</section>
