<?php
use GF\Core\Csrf;
/** @var string $version @var array $integrity @var bool $hasKey @var ?array $state @var array $backups @var string $maxUpload @var array $pending */
$kb = fn (int $b) => $b > 1048576 ? round($b / 1048576, 1) . ' MB' : round($b / 1024) . ' KB';
?>
<?php if ($state): ?>
<div class="alert error" role="alert">
  <p><strong>Aggiornamento in corso</strong> da <?= e($state['from']) ?> a <?= e($state['to']) ?> (fase: <?= e($state['phase']) ?>). Il sito pubblico è in manutenzione.</p>
  <div class="actions">
    <a class="btn btn-primary btn-small" href="/admin/sistema/completa">Completa aggiornamento</a>
    <form method="post" action="/admin/sistema/ripristina-versione" data-confirm="Ripristinare i file della versione <?= e($state['from']) ?>?">
      <?= Csrf::field() ?><button class="btn btn-small">Ripristina versione precedente</button>
    </form>
  </div>
</div>
<?php endif ?>
<?php if ($pending && !$state): ?>
<div class="alert error" role="alert">
  <p><strong><?= count($pending) ?> migrazioni del database in sospeso</strong> (di solito dopo un aggiornamento manuale dei file via FTP): <?= e(implode(', ', $pending)) ?>. Prima di applicarle viene salvato un backup del database.</p>
  <form method="post" action="/admin/sistema/migrazioni" data-confirm="Applicare le migrazioni del database?">
    <?= Csrf::field() ?><button class="btn btn-primary btn-small">Applica migrazioni</button>
  </form>
</div>
<?php endif ?>

<div class="cols">
  <section class="panel">
    <h2>Aggiornamento del CMS</h2>
    <p>Versione installata: <strong><?= e($version) ?></strong></p>
    <?php if (!$hasKey): ?>
    <p class="alert error">Chiave pubblica di rilascio assente: gli aggiornamenti sono disabilitati.</p>
    <?php else: ?>
    <p class="small muted">Carica il pacchetto <span class="mono"><?= e(SITE['package']) ?>-update-X.Y.Z.zip</span> <?= isset(SITE['editions']) ? 'scaricato dalla pubblicazione ufficiale' : 'prodotto dalla build sul tuo PC' ?>. Prima di applicarlo il CMS verifica firma digitale, versione, requisiti e ogni file, salva un backup del database e una copia dei file attuali, e mette il sito in manutenzione. Configurazione, media e contenuti non vengono toccati.</p>
    <form method="post" action="/admin/sistema/aggiorna" enctype="multipart/form-data" class="form" data-confirm="Applicare l’aggiornamento? Il sito sarà in manutenzione per qualche istante.">
      <?= Csrf::field() ?>
      <label>Pacchetto di aggiornamento <input type="file" name="package" accept=".zip,application/zip" required><span class="hint">Limite upload del server: <?= e($maxUpload) ?>.</span></label>
      <button class="btn btn-primary"<?= $state ? ' disabled' : '' ?>>Verifica e aggiorna</button>
    </form>
    <?php endif ?>
  </section>

  <section class="panel">
    <h2>Integrità dei file</h2>
    <?php if (!$integrity['available']): ?>
    <p class="small muted">Manifest non disponibile (installazione di sviluppo).</p>
    <?php elseif (!$integrity['changed'] && !$integrity['missing']): ?>
    <p><span class="dot ok" aria-hidden="true"></span> Tutti i file del codice corrispondono alla versione <?= e($integrity['version']) ?>.</p>
    <?php else: ?>
    <p><span class="dot warn" aria-hidden="true"></span> File diversi dalla versione distribuita: possono indicare modifiche manuali o una compromissione.</p>
    <ul class="plain small mono">
      <?php foreach (array_slice($integrity['changed'], 0, 20) as $f): ?><li>modificato: <?= e($f) ?></li><?php endforeach ?>
      <?php foreach (array_slice($integrity['missing'], 0, 20) as $f): ?><li>mancante: <?= e($f) ?></li><?php endforeach ?>
    </ul>
    <?php endif ?>
  </section>
</div>

<section class="panel" id="backup">
  <h2>Backup dei contenuti</h2>
  <p class="small muted">Il backup contiene pagine, articoli, progetti, media, impostazioni, redirect e revisioni. Utenti, password, 2FA e token non sono inclusi. I file restano in una cartella privata e si scaricano solo da qui.</p>
  <div class="actions">
    <form method="post" action="/admin/sistema/backup" class="inline">
      <?= Csrf::field() ?>
      <label class="check"><input type="checkbox" name="media" value="1" checked> Includi i file media</label>
      <button class="btn btn-primary">Crea backup</button>
    </form>
  </div>

  <?php if ($backups): ?>
  <table class="table">
    <thead><tr><th>File</th><th>Dimensione</th><th>Data</th><th><span class="sr-only">Azioni</span></th></tr></thead>
    <tbody>
    <?php foreach ($backups as $b): ?>
      <tr>
        <td class="mono small"><?= e($b['name']) ?></td>
        <td class="small"><?= e($kb($b['size'])) ?></td>
        <td class="small"><?= e(date('d/m/Y H:i', $b['time'])) ?></td>
        <td class="row-actions">
          <a href="/admin/sistema/backup/scarica?name=<?= e(rawurlencode($b['name'])) ?>">Scarica</a>
          <form method="post" action="/admin/sistema/backup/ripristina" data-confirm="Sostituire TUTTI i contenuti attuali con quelli di <?= e($b['name']) ?>? Verrà prima creato un backup di sicurezza.">
            <?= Csrf::field() ?><input type="hidden" name="name" value="<?= e($b['name']) ?>"><button class="linkish small">Ripristina</button>
          </form>
          <form method="post" action="/admin/sistema/backup/elimina" data-confirm="Eliminare definitivamente <?= e($b['name']) ?>?">
            <?= Csrf::field() ?><input type="hidden" name="name" value="<?= e($b['name']) ?>"><button class="linkish small danger">Elimina</button>
          </form>
        </td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>

  <h2>Ripristina da file</h2>
  <form method="post" action="/admin/sistema/backup/ripristina" enctype="multipart/form-data" class="form" data-confirm="Sostituire TUTTI i contenuti attuali con quelli del file caricato? Verrà prima creato un backup di sicurezza.">
    <?= Csrf::field() ?>
    <label>File di backup (.zip) <input type="file" name="backup" accept=".zip,application/zip" required>
      <span class="hint">Limite upload del server: <?= e($maxUpload) ?>. Per file più grandi copialo via FTP in <span class="mono">app/storage/backups/</span>: comparirà nell’elenco sopra.</span></label>
    <button class="btn">Carica e ripristina</button>
  </form>
</section>
