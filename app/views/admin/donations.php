<?php
use GF\Core\Csrf;
/** @var array $rows @var string $status @var array $statuses @var string $mode @var array $keys @var string $amounts @var bool $recurring @var array $totals @var string $webhookUrl */
$eur = fn (int $c) => number_format($c / 100, 2, ',', '.') . ' €';
?>
<section class="panel">
  <h2>Stripe <span class="badge <?= $mode === 'live' ? 'published' : 'draft' ?>"><?= $mode === 'live' ? 'Live: pagamenti reali' : 'Test' ?></span></h2>
  <p class="hint">I donatori pagano sulla pagina sicura di Stripe (Checkout): questo sito non riceve dati di carta. Le chiavi sono salvate cifrate e mostrate solo in parte. Salvare, verificare e rimborsare richiede di confermare password e codice 2FA.</p>
  <form method="post" action="/admin/donazioni" class="form">
    <?= Csrf::field() ?><input type="hidden" name="action" value="settings">
    <label class="field">Modalità attiva
      <select name="mode"><option value="test"<?= $mode === 'test' ? ' selected' : '' ?>>Test (nessun addebito reale)</option><option value="live"<?= $mode === 'live' ? ' selected' : '' ?>>Live</option></select></label>
    <div class="grid">
      <?php foreach (['test' => 'Test', 'live' => 'Live'] as $m => $label): ?>
      <fieldset class="repeat"><legend>Chiavi <?= $label ?></legend>
        <label class="field">Chiave segreta (sk_<?= $m ?>_… o chiave limitata rk_<?= $m ?>_…)
          <input name="sk_<?= $m ?>" type="password" autocomplete="off" placeholder="<?= e($keys[$m]['sk'] ?: 'non impostata') ?>"></label>
        <?php if ($keys[$m]['sk']): ?><label class="check"><input type="checkbox" name="clear_sk_<?= $m ?>"> Rimuovi</label><?php endif ?>
        <label class="field">Segreto webhook (whsec_…)
          <input name="whsec_<?= $m ?>" type="password" autocomplete="off" placeholder="<?= e($keys[$m]['whsec'] ?: 'non impostato') ?>"></label>
        <?php if ($keys[$m]['whsec']): ?><label class="check"><input type="checkbox" name="clear_whsec_<?= $m ?>"> Rimuovi</label><?php endif ?>
      </fieldset>
      <?php endforeach ?>
    </div>
    <p class="hint">Lascia vuoto un campo per mantenere il valore salvato.</p>
    <label class="field">Importi suggeriti in euro (separati da virgole, max 6) <input name="amounts" value="<?= e($amounts) ?>"></label>
    <label class="check"><input type="checkbox" name="recurring" value="1"<?= $recurring ? ' checked' : '' ?>> Consenti donazioni mensili ricorrenti</label>
    <p><button class="btn btn-primary">Salva impostazioni</button></p>
  </form>
  <div class="actions">
    <form method="post" action="/admin/donazioni"><?= Csrf::field() ?><input type="hidden" name="action" value="check"><button class="btn btn-small">Verifica connessione</button></form>
    <form method="post" action="/admin/donazioni" data-confirm="Creare su Stripe l’endpoint webhook per <?= e($webhookUrl) ?> (modalità <?= e($mode) ?>)?"><?= Csrf::field() ?><input type="hidden" name="action" value="webhook"><button class="btn btn-small">Crea webhook su Stripe</button></form>
  </div>
  <p class="hint">Webhook: <code><?= e($webhookUrl) ?></code>. «Crea webhook» lo registra via API con gli eventi necessari e salva il segreto; in alternativa crealo dalla dashboard Stripe e incolla qui il segreto.</p>
</section>

<section class="panel">
  <h2>Donazioni</h2>
  <?php if ($totals): ?>
  <p><?php foreach ($totals as $t): ?><span class="badge"><?= (int) $t['y'] ?>: <?= $eur((int) $t['cents']) ?> (<?= (int) $t['n'] ?>)</span> <?php endforeach ?></p>
  <?php endif ?>
  <form method="get" action="/admin/donazioni" class="actions">
    <label class="field">Stato <select name="stato"><option value="">Tutti</option><?php foreach ($statuses as $k => $l): ?><option value="<?= $k ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></label>
    <button class="btn btn-small">Filtra</button>
  </form>
  <?php if (!$rows): ?><p class="muted">Nessuna donazione.</p><?php else: ?>
  <table class="table">
    <thead><tr><th>Data</th><th>Importo</th><th>Tipo</th><th>Stato</th><th>Sostenitore pubblico</th><th>Riferimento Stripe</th><th><span class="sr-only">Azioni</span></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $d): ?>
      <tr>
        <td class="small"><?= e(date('d/m/Y H:i', strtotime($d['created_at']))) ?><?= $d['livemode'] ? '' : ' <span class="badge draft">test</span>' ?></td>
        <td><strong><?= $eur((int) $d['amount']) ?></strong></td>
        <td><?= $d['recurring'] ? 'Mensile' : 'Singola' ?></td>
        <td><span class="badge <?= $d['status'] === 'paid' ? 'published' : 'draft' ?>"><?= e($statuses[$d['status']] ?? $d['status']) ?></span></td>
        <td><?= $d['public_name'] !== null ? e($d['public_name']) : '<span class="muted">—</span>' ?></td>
        <td class="small mono"><?= e((string) ($d['payment_intent'] ?: $d['session_id'] ?: $d['invoice_id'])) ?></td>
        <td class="row-actions">
          <?php if ($d['status'] === 'paid' && $d['payment_intent']): ?>
          <form method="post" action="/admin/donazioni/<?= (int) $d['id'] ?>/rimborso">
            <?= Csrf::field() ?>
            <label class="sr-only" for="rf<?= (int) $d['id'] ?>">Scrivi RIMBORSA per confermare</label>
            <input id="rf<?= (int) $d['id'] ?>" name="confirm" placeholder="RIMBORSA" size="9" autocomplete="off">
            <button class="linkish small danger">Rimborsa</button>
          </form>
          <?php endif ?>
        </td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>
</section>
