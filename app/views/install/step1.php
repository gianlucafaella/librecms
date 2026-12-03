<?php use GF\Core\Csrf; /** @var bool $hasVerifier @var ?string $tokenFile */ ?>
<?php if (isset(SITE['editions'])): ?>
<p class="lead">Questa procedura installa <strong><?= e(SITE['product']) ?></strong> sul tuo hosting: requisiti, database, scelta tra <strong>Portfolio</strong>, <strong>Blog</strong>, <strong>Podcast</strong> e <strong>Negozio</strong>, e account amministratore con verifica in due passaggi.</p>
<?php else: ?>
<p class="lead">Questa procedura configura il CMS di <strong><?= e(SITE['domain']) ?></strong> sul tuo hosting: requisiti, database, sito e account amministratore con verifica in due passaggi.</p>
<?php endif ?>
<ul class="req">
  <li>PHP <?= e(substr(SITE['php_min'], 0, 3)) ?> o superiore con PDO MySQL, OpenSSL, Sodium, mbstring, fileinfo</li>
  <li>Database MySQL 8.0+ o MariaDB 10.6+ <strong>già creato</strong> dal pannello dell’hosting, con il relativo utente</li>
  <li>HTTPS attivo sul dominio</li>
  <li>Un’app Authenticator sul telefono (Google Authenticator, Microsoft Authenticator, Aegis, 2FAS…)</li>
</ul>
<?php if (!$hasVerifier): ?>
  <div class="alert">Il file di verifica del token non è presente: il pacchetto non è completo. Usa lo ZIP generato dallo script di build.</div>
<?php else: ?>
<?php if ($tokenFile): ?>
<h2 class="code-title">Codice di installazione</h2>
<p>Serve a dimostrare che il sito è tuo: lo trovi in un file che solo chi gestisce l’hosting può aprire.</p>
<ol class="code-steps">
  <li>Apri il pannello del tuo hosting e poi il <strong>File Manager</strong> (oppure un programma FTP come FileZilla).</li>
  <li>Entra nella cartella <code><?= e(dirname($tokenFile)) ?></code>.</li>
  <li>Apri il file <code><?= e(basename($tokenFile)) ?></code> (di solito: clic destro → <em>Modifica</em> o <em>Visualizza</em>).</li>
  <li>Copia il codice di 16 caratteri, simile a <code>K7QM-2XPA-9HTD-R4WN</code>, e incollalo qui sotto.</li>
</ol>
<form method="post" class="form">
  <?= Csrf::field() ?>
  <label>Codice
    <input name="token" type="text" autocomplete="off" required autofocus spellcheck="false" autocapitalize="characters" placeholder="XXXX-XXXX-XXXX-XXXX">
    <small class="muted">Maiuscole, spazi e trattini non contano. Il codice vale una sola volta e il file si cancella da solo a fine installazione.</small>
  </label>
  <button class="btn btn-primary">Inizia <span aria-hidden="true">→</span></button>
</form>
<details class="code-help">
  <summary>Non trovi il file?</summary>
  <ul>
    <li>Controlla di essere nella cartella dove hai caricato i file del sito: accanto a <code>app</code> devono esserci <code>index.php</code> e <code>assets</code>.</li>
    <li>Se l’hai cancellato per errore, <strong>ricarica questa pagina</strong>: viene creato un nuovo file con un nuovo codice.</li>
  </ul>
</details>
<?php else: ?>
<form method="post" class="form">
  <?= Csrf::field() ?>
  <label>Token di installazione
    <input name="token" type="password" autocomplete="off" required autofocus spellcheck="false">
    <small class="muted">Ti è stato consegnato separatamente dal pacchetto ZIP. È monouso.</small>
  </label>
  <button class="btn btn-primary">Inizia <span aria-hidden="true">→</span></button>
</form>
<?php endif ?>
<?php endif ?>
