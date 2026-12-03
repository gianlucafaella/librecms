<?php /** @var string $siteUrl */ ?>
<p class="lead">Installazione completata. L’installer è ora <strong>bloccato definitivamente</strong> e il token è stato invalidato.</p>
<ul class="req">
  <li>Il sito pubblico è online.</li>
  <li>L’area riservata è su <code>/admin</code>: accedi con email, password e codice dell’app Authenticator.</li>
  <?php if (isset(SITE['editions'])): ?><li>Al primo accesso trovi una breve presentazione del pannello, con le istruzioni per collegare Claude Code.</li><?php endif ?>
  <li>Se hai caricato <code>setup.php</code>, verifica che sia stato rimosso.</li>
</ul>
<div class="form-actions"><a class="btn btn-primary" href="/">Vai al sito <span aria-hidden="true">→</span></a></div>
