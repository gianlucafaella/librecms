<?php use GF\Core\Csrf; use GF\Core\View; /** @var array $checks @var bool $blocking */ ?>
<p class="lead">Controllo automatico dell’ambiente. I controlli <em>opzionali</em> non bloccano l’installazione.</p>
<?= View::partial('partials/checks', ['rows' => $checks]) ?>
<form method="post" class="form-actions">
  <?= Csrf::field() ?>
  <a class="btn btn-ghost" href="/install/2">Ripeti i controlli</a>
  <button class="btn btn-primary"<?= $blocking ? ' disabled' : '' ?>>Prosegui <span aria-hidden="true">→</span></button>
</form>
