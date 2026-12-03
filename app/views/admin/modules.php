<?php
use GF\Core\Csrf;
/** @var string $edition @var array $areas @var array $available @var array $active @var array $info */
$others = array_diff(array_keys(SITE['editions']), $areas);
?>
<h2>Aree del sito</h2>
<p class="hint">Configurazione scelta all’installazione: <strong><?= e($edition) ?></strong> (decide la homepage). Puoi aggiungere le altre aree in qualsiasi momento: vengono create solo le pagine e le voci di menu che mancano, <strong>senza modificare contenuti, pagine o menu esistenti</strong>.</p>
<ul class="module-list panel">
  <?php foreach ($areas as $a): ?>
  <li><strong><?= e(SITE['editions'][$a]['label']) ?></strong> — attiva<p class="hint"><?= e(SITE['editions'][$a]['text'] ?? '') ?></p></li>
  <?php endforeach ?>
  <?php foreach ($others as $a): ?>
  <li>
    <form method="post" action="/admin/moduli" class="inline">
      <?= Csrf::field() ?>
      <input type="hidden" name="area" value="<?= e($a) ?>">
      <strong><?= e(SITE['editions'][$a]['label']) ?></strong> <button class="btn">Attiva</button>
    </form>
    <p class="hint"><?= e(SITE['editions'][$a]['text'] ?? '') ?></p>
  </li>
  <?php endforeach ?>
</ul>

<h2>Moduli</h2>
<p class="hint">Qui trovi i moduli compatibili con le aree attive. Un modulo spento <strong>conserva i suoi contenuti</strong>, ma le sue pagine e funzioni pubbliche non sono più raggiungibili e le voci di menu relative vengono nascoste. Riaccendendolo torna tutto com’era.</p>
<form method="post" action="/admin/moduli" class="panel">
  <?= Csrf::field() ?>
  <ul class="module-list">
    <?php foreach ($available as $m): [$label, $text] = $info[$m] ?? [$m, '']; $missing = $m === 'pdf' && !GF\Modules\Pdf::available(); ?>
    <li>
      <label class="check"><input type="checkbox" name="modules[]" value="<?= e($m) ?>"<?= in_array($m, $active, true) ? ' checked' : '' ?><?= $missing ? ' disabled' : '' ?>> <strong><?= e($label) ?></strong></label>
      <p class="hint"><?= e($text) ?><?php if ($missing): ?> <strong>Non disponibile:</strong> richiede la libreria mPDF in <code>app/vendor/</code> (vedi la documentazione).<?php endif ?></p>
    </li>
    <?php endforeach ?>
  </ul>
  <button class="btn btn-primary">Salva moduli</button>
</form>
