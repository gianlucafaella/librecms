<?php use GF\Core\Csrf; /** @var array $available @var array $applied */ ?>
<p class="lead">Creazione delle tabelle con migrazioni versionate. Se un passaggio si interrompe puoi rieseguirlo: le migrazioni completate vengono saltate e ogni istruzione è idempotente.</p>
<ul class="list-lines">
  <?php foreach ($available as $v): ?>
  <li><span class="mono"><?= in_array($v, $applied, true) ? '✓' : '·' ?></span><?= e($v) ?></li>
  <?php endforeach ?>
</ul>
<form method="post" class="form-actions">
  <?= Csrf::field() ?>
  <button class="btn btn-primary"><?= count($applied) === count($available) ? 'Prosegui' : 'Esegui migrazioni' ?> <span aria-hidden="true">→</span></button>
</form>
