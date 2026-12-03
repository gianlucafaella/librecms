<?php /** @var array $codes */ ?>
<div class="panel narrow">
  <p>Questi sono i tuoi <strong>codici di recupero monouso</strong>. Salvali subito in un luogo sicuro (password manager): non verranno più mostrati. I codici precedenti non sono più validi.</p>
  <ol class="codes mono"><?php foreach ($codes as $c): ?><li><?= e($c) ?></li><?php endforeach ?></ol>
  <a class="btn btn-primary" href="/admin/security">Li ho salvati <span aria-hidden="true">→</span></a>
</div>
