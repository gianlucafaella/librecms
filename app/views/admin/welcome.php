<?php
use GF\Core\Csrf;
use GF\Repositories\Content;
/** @var int $slide @var array $slides @var string $edition @var array $info @var array $modules @var string $siteUrl */
$types = Content::types();
$on = fn (string $m) => in_array($m, $modules, true);
// Voci del pannello per questa installazione: [link, nome, a cosa serve].
$tour = [];
$typeText = [
    'post' => 'Articoli: editor visuale, copertina, tag, SEO, revisioni. Stato bozza, pubblicato o programmato.',
    'portfolio' => 'Lavori del portfolio: immagini, cliente, anno, tecnologie usate e link al progetto.',
    'project' => 'Progetti: schede con descrizione, tecnologie e link, separate dai lavori.',
    'podcast' => 'Episodi: titolo, note, file audio (da Media o URL https) e serie. Compaiono nel catalogo, nel player e nel feed RSS.',
    'song' => 'Brani: file audio, copertina e artisti. Finiscono nel catalogo e si ascoltano dal player fisso in basso.',
];
foreach ($types as $t => $ti) {
    $tour[] = ['/admin/contenuti/' . $t, $ti['plural'], $typeText[$t] ?? ''];
}
if ($on('podcast')) $tour[] = ['/admin/serie', 'Serie', 'Raggruppano gli episodi: ogni serie ha la sua pagina e la sua copertina.'];
if ($on('music')) $tour[] = ['/admin/artisti', 'Artisti', 'Pagine degli artisti con i loro brani.'];
if ($on('homesections')) $tour[] = ['/admin/categorie', 'Categorie', 'Categorie e sottocategorie, con archivi e sezioni della homepage.'];
if ($on('authors')) $tour[] = ['/admin/autori', 'Autori', 'Profili e firme. Il ruolo Autore scrive bozze che un editor rivede.'];
if ($on('shop')) {
    $tour[] = ['/admin/prodotti', 'Prodotti', 'Catalogo: prezzi, saldi, magazzino, varianti (taglia, colore…), prodotti digitali e categorie.'];
    $tour[] = ['/admin/ordini', 'Ordini', 'Stato degli ordini, conferma dei bonifici, spedizione con tracking. Il cliente riceve un’email a ogni passaggio.'];
    $tour[] = ['/admin/negozio', 'Negozio', 'Vista del catalogo, IVA, pagamenti, spedizioni, coupon ed email degli ordini.'];
}
$tour[] = ['/admin/pagine', 'Pagine', 'Home, chi sono, contatti, privacy e cookie policy.'];
if ($on('menu')) $tour[] = ['/admin/menu', 'Menu', 'Voci e ordine del menu principale.'];
$tour[] = ['/admin/media', 'Media', 'Immagini e file audio. Scrivi sempre il testo alternativo delle immagini.'];
// Il flusso di lavoro tipico, per configurazione.
$flow = [
    'portfolio' => ['Apri <strong>Portfolio</strong> e premi <em>Nuovo</em>.', 'Carica le immagini e scegli la copertina.', 'Compila cliente, anno, tecnologie e link.', 'Salva come bozza, guarda l’anteprima, poi pubblica.'],
    'blog' => ['Crea le <strong>Categorie</strong> (anche sottocategorie).', 'Apri <strong>Blog</strong> → <em>Nuovo</em>: testo, copertina, categoria, tag.', 'Aggiungi note e bibliografia se ti servono.', 'Pubblica subito o scegli data e ora per programmare.'],
    'shop' => ['In <strong>Negozio → Pagamenti</strong> attiva bonifico, Stripe o PayPal.', 'Controlla <strong>Spedizioni</strong> e aliquote IVA, poi completa la pagina <strong>Condizioni di vendita</strong>.',
        'Apri <strong>Prodotti</strong> → <em>Crea</em>: prezzo, foto, magazzino o varianti.', 'Configura <strong>Email</strong>: senza, i clienti non ricevono conferme né link di download.'],
    'podcast' => ['Crea una <strong>Serie</strong> con nome e copertina.', 'Carica il file audio in <strong>Media</strong> (mp3, m4a o ogg).', 'Apri <strong>Podcast</strong> → <em>Nuovo</em>, scegli l’audio dall’elenco e la serie.', 'Pubblica: l’episodio entra nel catalogo, nel player e nel feed RSS.'],
][$edition] ?? [];
$examples = [
    'portfolio' => ['Elenca i lavori del portfolio in bozza.', 'Crea una bozza di lavoro “Rebranding Caffè Roma”, cliente Caffè Roma, anno 2025, tecnologie Figma e WordPress.', 'Correggi i refusi nella pagina “Chi sono” senza cambiare la struttura.'],
    'blog' => ['Elenca gli articoli in bozza.', 'Scrivi una bozza di articolo su “10 consigli per la privacy online” con tag privacy e sicurezza.', 'Rileggi l’ultimo articolo pubblicato e proponi una descrizione SEO sotto i 160 caratteri.'],
    'shop' => ['Elenca le pagine in bozza.', 'Scrivi una bozza della pagina «Chi siamo» per un negozio di ceramiche artigianali.', 'Rileggi le condizioni di vendita e segnala cosa manca.'],
    'podcast' => ['Elenca gli episodi in bozza.', 'Crea una bozza di episodio “Puntata 1 — Le origini” con queste note: …', 'Scrivi le note dell’episodio a partire da questa trascrizione: …'],
][$edition] ?? [];
$claudeMd = "## Sito LibreCMS\n"
    . "Il sito si gestisce con l'API REST in \$GF_API_URL/api/v1 (token Bearer in \$GF_API_TOKEN, mai scriverlo nei file).\n"
    . "- GET /api/v1 → permessi del token e tipi di contenuto (" . implode(', ', array_keys($types)) . ")\n"
    . "- GET/POST /api/v1/entries, GET/PATCH/DELETE /api/v1/entries/{id}\n"
    . "- GET/PATCH /api/v1/pages/{id o slug}, GET/POST /api/v1/media\n"
    . "Crea sempre i contenuti in bozza (status: draft) e chiedimi prima di pubblicare o eliminare.";
?>
<nav class="tour-steps" aria-label="Passaggi della guida">
  <ol>
    <?php foreach ($slides as $i => $s): $n = $i + 1; ?>
    <li><a href="/admin/benvenuto?p=<?= $n ?>"<?= $n === $slide ? ' aria-current="step"' : '' ?>><span class="mono"><?= $n ?></span> <?= e($s) ?></a></li>
    <?php endforeach ?>
  </ol>
</nav>

<section class="panel tour">
<?php if ($slide === 1): ?>
  <p class="eyebrow mono">LibreCMS <?= e(GF_VERSION) ?> · configurazione <?= e($info['label'] ?? $edition) ?></p>
  <h2>Il tuo sito è pronto</h2>
  <p class="lead"><?= e($info['text'] ?? '') ?></p>
  <p>In cinque passaggi vedi come è fatto il pannello di questa configurazione, cosa fare per prima cosa, come restano protetti sito e account e come collegare <strong>Claude Code</strong> per lavorare sui contenuti dal tuo computer.</p>
  <p class="small muted">Puoi chiudere la guida quando vuoi: la ritrovi nel menu a sinistra alla voce <strong>Guida</strong>.</p>

<?php elseif ($slide === 2): ?>
  <h2>Il pannello del tuo <?= e($info['label'] ?? 'sito') ?></h2>
  <p>Queste sono le voci del menu a sinistra per la configurazione che hai scelto e per i moduli attivi ora.</p>
  <dl class="tour-list">
    <?php foreach ($tour as [$href, $label, $text]): ?>
    <dt><a href="<?= e($href) ?>"><?= e($label) ?></a></dt><dd><?= e($text) ?></dd>
    <?php endforeach ?>
  </dl>
  <?php if ($flow): ?>
  <h3>Come si pubblica</h3>
  <ol class="tour-flow"><?php foreach ($flow as $f): ?><li><?= $f ?></li><?php endforeach ?></ol>
  <?php endif ?>
  <p class="small muted">Ogni salvataggio crea una revisione: dalla scheda del contenuto puoi tornare a una versione precedente.</p>

<?php elseif ($slide === 3): ?>
  <h2>Primi passi</h2>
  <ol class="tour-flow">
    <li><a href="/admin/aspetto"><strong>Aspetto</strong></a>: nome del sito, logo, favicon e colori.</li>
    <li><a href="/admin/moduli"><strong>Moduli</strong></a>: accendi solo le funzioni che ti servono. Spegnere un modulo non cancella i suoi contenuti.</li>
    <li><a href="/admin/pagine"><strong>Pagine</strong></a>: completa le pagine di esempio. La <strong>Privacy policy</strong> resta in bozza finché non la scrivi tu.</li>
    <li><a href="/admin/impostazioni"><strong>Impostazioni</strong></a>: payoff, email, social e descrizione SEO predefinita.</li>
    <li><a href="/admin/sistema#backup"><strong>Sistema</strong></a>: crea un primo backup e scaricalo sul tuo computer.</li>
  </ol>

<?php elseif ($slide === 4): ?>
  <h2>Sicurezza e aggiornamenti</h2>
  <ul class="tour-flow">
    <li>L’accesso chiede sempre password e codice dell’app Authenticator. Tieni i <strong>10 codici di recupero</strong> in un posto sicuro: servono se perdi il telefono. Li rigeneri da <a href="/admin/security">Sicurezza</a>.</li>
    <li>Per aggiornare LibreCMS scarica il pacchetto <span class="mono"><?= e(SITE['package']) ?>-update-X.Y.Z.zip</span> e caricalo in <a href="/admin/sistema"><strong>Sistema</strong> → Aggiornamento del CMS</a>. Non serve FTP.</li>
    <li>Prima di modificare qualsiasi file il CMS controlla la firma del pacchetto, salva un backup del database e una copia dei file. Se qualcosa va storto puoi tornare alla versione precedente dalla stessa pagina.</li>
    <li>Il <a href="/admin/registro"><strong>Registro attività</strong></a> mostra accessi e modifiche, comprese quelle fatte tramite API.</li>
  </ul>

<?php else: ?>
  <h2>Collega Claude Code</h2>
  <p><strong>Claude Code</strong> può leggere e modificare i contenuti del sito tramite l’API, con un token personale. Il token vede solo contenuti, pagine e media: codice, utenti e impostazioni restano nel pannello con la 2FA.</p>
  <ol class="tour-flow">
    <li>Apri <a href="/admin/security#token"><strong>Sicurezza</strong> → Token API (Claude Code)</a>. Dai un nome al token (es. “Claude Code – PC studio”), scegli i permessi e la scadenza, conferma con password e codice 2FA.</li>
    <li>Copia il token che inizia con <span class="mono">gfk_</span>: viene mostrato <strong>una sola volta</strong>.</li>
    <li>Sul tuo computer apri PowerShell e salva indirizzo e token come variabili d’ambiente (mai in un file del progetto):
      <pre class="tour-code">setx GF_API_URL "<?= e($siteUrl) ?>"
setx GF_API_TOKEN "gfk_…il tuo token…"</pre>
      Su macOS o Linux aggiungi al file <span class="mono">~/.zshrc</span> o <span class="mono">~/.bashrc</span>: <span class="mono">export GF_API_URL=… GF_API_TOKEN=…</span></li>
    <li>Chiudi e riapri il terminale, poi avvia Claude Code nella cartella in cui lavori. Per spiegargli il sito una volta per tutte, aggiungi al file <span class="mono">CLAUDE.md</span> di quella cartella:
      <pre class="tour-code"><?= e($claudeMd) ?></pre></li>
    <li>Ora chiedi in italiano, per esempio:
      <ul><?php foreach ($examples as $x): ?><li>«<?= e($x) ?>»</li><?php endforeach ?></ul></li>
  </ol>
  <p class="small muted">Ogni modifica fatta da Claude Code crea una revisione e compare nel Registro attività come “API: nome del token”. Per bloccarlo subito premi <strong>Revoca</strong> accanto al token. L’elenco completo degli endpoint è nel file <span class="mono">docs/API.md</span> del pacchetto.</p>
  <h3>Personalizzare aspetto e modelli</h3>
  <p>Claude Code può anche adattare il sito: colori, impaginazione, sezioni della homepage. Si lavora sul tuo computer, non dal web: scarica via FTP il file <span class="mono">CLAUDE.md</span> e la cartella <span class="mono">app/views/</span>, chiedi la modifica a Claude Code in quella cartella e ricarica solo <span class="mono">assets/css/custom.css</span> e <span class="mono">app/custom/</span>. Gli aggiornamenti non toccano mai questi file. La procedura passo per passo è in <span class="mono">docs/PERSONALIZZARE.md</span> del pacchetto.</p>
<?php endif ?>
</section>

<div class="actions tour-nav">
  <?php if ($slide > 1): ?><a class="btn" href="/admin/benvenuto?p=<?= $slide - 1 ?>"><span aria-hidden="true">←</span> Indietro</a><?php endif ?>
  <?php if ($slide < count($slides)): ?><a class="btn btn-primary" href="/admin/benvenuto?p=<?= $slide + 1 ?>">Avanti <span aria-hidden="true">→</span></a><?php endif ?>
  <form method="post" action="/admin/benvenuto" class="inline">
    <?= Csrf::field() ?><button class="<?= $slide === count($slides) ? 'btn btn-primary' : 'linkish' ?>"><?= $slide === count($slides) ? 'Ho finito, vai alla dashboard' : 'Chiudi la guida' ?></button>
  </form>
</div>
