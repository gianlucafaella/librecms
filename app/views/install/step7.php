<?php use GF\Core\Csrf; use GF\Core\View; /** @var array $results @var bool $blocking */ ?>
<p class="lead">Controllo finale di tabelle, configurazione, autenticazione, filesystem e sicurezza.</p>
<?= View::partial('partials/checks', ['rows' => array_map(fn ($r) => ['label' => $r[0], 'status' => $r[1], 'detail' => $r[2]], $results)]) ?>
<form method="post" class="form-actions">
  <?= Csrf::field() ?>
  <a class="btn btn-ghost" href="/install/7">Ripeti verifica</a>
  <button class="btn btn-primary"<?= $blocking ? ' disabled' : '' ?>>Completa l’installazione <span aria-hidden="true">→</span></button>
</form>
