# LibreCMS

CMS in PHP e MySQL/MariaDB per hosting condivisi: si carica via FTP o dal File Manager, si installa dal browser, si amministra da `/admin`. Non servono SSH, Composer o npm.

Al momento dell'installazione si sceglie una **configurazione**:

| Configurazione | Per chi | Contenuti |
|---|---|---|
| **Portfolio** | professionisti, creativi | lavori, progetti, articoli, pagine profilo e CV |
| **Blog** | riviste, associazioni, autori | articoli, categorie, autori, note, podcast facoltativo, donazioni facoltative |
| **Podcast** | podcast e musica | serie ed episodi, artisti e brani, catalogo con ricerca e lettore |
| **Negozio** | botteghe, artigiani, editori | prodotti con varianti e magazzino, prodotti digitali, carrello, pagamenti, spedizioni, ordini con tracking, account dei clienti |

Tutte le configurazioni hanno accessi con 2FA obbligatoria, ruoli (amministratore, editor), backup e ripristino dal pannello, aggiornamenti firmati, redirect, invio di email (SMTP o OAuth con Microsoft 365 e Gmail) e il **builder visuale** delle pagine (sezioni, colonne e blocchi).

Le aree delle altre configurazioni si possono **attivare anche dopo l'installazione** da **/admin → Moduli → Aree del sito**: pagine, contenuti e menu esistenti non vengono toccati, si aggiungono solo le pagine e le voci di menu che mancano.

Documenti: [INSTALLAZIONE.md](INSTALLAZIONE.md) · [AGGIORNAMENTO.md](AGGIORNAMENTO.md) · [LICENSE.txt](../LICENSE.txt) (MIT).

## Moduli

Si accendono e si spengono da **/admin → Moduli** (solo amministratori). Un modulo spento **conserva i suoi contenuti** nel database, ma le sue pagine pubbliche rispondono 404, le voci di menu collegate spariscono e la sua sezione del pannello non è più raggiungibile. Quando lo riaccendi torna tutto com'era. Accendere un modulo applica le sue migrazioni del database, se mancano.

| Modulo | Portfolio | Blog | Podcast | Negozio | Cosa fa |
|---|:-:|:-:|:-:|:-:|---|
| Negozio | | | | ● | catalogo, carrello, cassa, pagamenti, ordini, account dei clienti |
| Podcast | | ○ | ● | | episodi con audio, serie, feed RSS |
| Musica | | | ● | | brani con audio, artisti |
| Menu | ● | ● | ● | ● | menu principale modificabile |
| Categorie e homepage a sezioni | | ● | | | categorie con sottocategorie, homepage a sezioni |
| Autori | | ● | | | profili autore, firma, ruolo Autore con revisione |
| Note e bibliografia | ○ | ● | | | note a piè di pagina, bibliografia |
| Video e audio incorporati | ● | ● | ○ | ○ | YouTube, Vimeo, Spotify, SoundCloud caricati solo dopo il clic |
| PDF | ○ | ○ | | | scaricamento dei contenuti in PDF (richiede mPDF, vedi sotto) |
| Protezione dalla copia | | ○ | | | scoraggia la copia del testo |
| Donazioni (Stripe) | | ○ | | | donazioni singole e mensili con Stripe Checkout |
| Collaborazioni | ○ | ○ | | | modulo pubblico per proporre una collaborazione |
| Sostenitori | | ○ | | | pagine di sostenitori e donatori |

● attivo dopo l'installazione · ○ disponibile, spento all'inizio · vuoto: non disponibile in quella configurazione (diventa disponibile attivando l'area corrispondente).

**PDF.** La libreria mPDF (GPL-2.0-only, circa 13 MB) non è nel pacchetto. Finché non viene caricata in `app/vendor/` (con il suo `autoload.php`), il modulo compare come «Non disponibile» e non si può accendere.

## Configurazione Podcast

- Le **serie** raggruppano gli episodi, gli **artisti** raggruppano i brani: sono due cataloghi distinti, ciascuno con copertina, descrizione e pagina pubblica (`/serie/<nome>/`, `/artisti/<nome>/`).
- Catalogo in homepage, archivi `/podcast/` e `/brani/`, elenco `/artisti/`, ricerca `/cerca/` su titoli, descrizioni, serie e artisti.
- Lettore fisso in basso: play e pausa, avanzamento con trascinamento, volume, precedente e successivo, coda (aggiungi, rimuovi, svuota). La coda resta salvata nel browser. Il lettore usa i tasti multimediali del sistema tramite Media Session.
- La riproduzione **continua mentre si naviga** nel sito: i link interni sostituiscono solo il contenuto della pagina. Indirizzo, cronologia, titolo e messaggi per i lettori di schermo restano corretti.
- Non ci sono abbonamenti, raccomandazioni né integrazione con Spotify. Gli embed di Spotify del modulo «Video e audio incorporati» sono semplici lettori esterni, caricati solo dopo il clic.

## Configurazione Negozio

- **Prodotti** con prezzo, prezzo scontato, immagini, categorie, magazzino e **varianti** (per esempio taglia e colore, ciascuna con prezzo e quantità). Catalogo `/negozio/` a griglia o elenco, con ricerca e filtri per categoria, prezzo, attributi e disponibilità.
- **Prodotti digitali**: il file si scarica dalla pagina dell'ordine e dall'account, con limite di download e scadenza.
- **Carrello e cassa**: coupon (percentuale, importo fisso o spedizione gratuita, con minimo d'ordine e validità), spedizioni per zona (tariffa fissa, gratuita sopra una soglia, ritiro in sede), aliquote IVA per paese, prezzi IVA inclusa o esclusa. Una sola valuta: euro. Il negozio non emette fatture.
- **Pagamenti**: bonifico (con IBAN mostrato al cliente), Stripe Checkout, PayPal. I webhook confermano il pagamento e l'importo viene controllato.
- **Ordini** in **/admin → Ordini**: stati, conferma dei bonifici, spedizione con numero di tracking e link al corriere (Poste, BRT, DHL, UPS, FedEx). Il cliente riceve un'email a ogni passaggio; i testi si modificano in **Negozio → Email**.
- **Account dei clienti** (`/account/`): registrazione con conferma via email, storico degli ordini, download, indirizzi salvati, password dimenticata, eliminazione dell'account. Si può sempre acquistare anche come ospite.
- Dopo l'installazione la pagina **Condizioni di vendita** è in bozza: va completata e pubblicata prima di aprire il negozio.

## Aspetto e marchio

In **/admin → Aspetto** (solo amministratori):

- **Nome del sito.**
- **Logo e favicon**: PNG, JPEG o WebP, convertiti in WebP. SVG non è accettato per sicurezza.
- **Colore principale e colore d'accento.**

Il testo sopra i colori viene corretto automaticamente fino al contrasto WCAG 4.5:1, sia nel tema chiaro sia in quello scuro. Ogni elemento si può riportare al marchio LibreCMS predefinito.

Il marchio predefinito è originale:
- il logo «LibreCMS» disegnato a tracciati: «Libre» in blu, «CMS» più sottile, punto giallo sulla «i», in versione per sfondo chiaro e scuro;
- la favicon «li» con lo stesso punto giallo.

Il kit completo (anche monocromatico) è in `sites/eucms/brand/` del repository, con colori e regole d'uso.

Entrambi restano leggibili a 16 px e su sfondo chiaro e scuro.

## Requisiti

- **PHP 8.2 o superiore.** Estensioni: pdo_mysql, openssl, sodium, mbstring, fileinfo, json, session. Consigliate: gd con WebP (conversione delle immagini) e zip (aggiornamenti e backup).
- **MySQL o MariaDB** con InnoDB e utf8mb4, con un database vuoto e un utente con i permessi CREATE, ALTER, INDEX, INSERT, UPDATE, DELETE, SELECT, DROP, REFERENCES.
- **Server web**: Apache o LiteSpeed con `.htaccess` attivo. Con nginx la cartella `app/` deve stare fuori dalla document root.
- **HTTPS** attivo sul dominio.

L'installer controlla tutti questi requisiti con verifiche reali e si ferma se manca qualcosa.

**Perché 8.2.** Nel codice non ci sono costrutti di PHP 8.3 o 8.4. Il minimo è 8.2 perché è il ramo più vecchio ancora supportato dagli sviluppatori di PHP: la versione 8.1 è fuori supporto dal 31/12/2025.

## Versioni provate e stato del supporto

Stato del supporto verificato il 25/11/2026 sulla fonte ufficiale per PHP ([php.net/supported-versions](https://www.php.net/supported-versions.php)) e su [endoflife.date](https://endoflife.date) per MySQL e MariaDB. Per MySQL conviene confermare sulla pagina ufficiale di Oracle.

### Provate

| Componente | Versione | Cosa è stato verificato |
|---|---|---|
| PHP | **8.4.28** | installazione pulita delle tre configurazioni; aggiornamento da copie dei dati di due siti esistenti (Portfolio e Blog con podcast); pacchetto completo (estrazione con `setup.php`, installer, aggiornamenti firmati, backup e ripristino); lettore nel browser |
| PHP | **8.2.36** | installazione pulita delle tre configurazioni, con tutti i controlli |
| MariaDB | **11.4.13** | tutte le prove qui sopra |

Le prove usano il server di sviluppo di PHP, non Apache o LiteSpeed. Le regole `.htaccess` sono verificate dall'installer sul server reale.

### Non provate

| Componente | Versioni | Note |
|---|---|---|
| PHP | 8.3, 8.5, 8.6 | 8.3 sta tra le due versioni provate. 8.5 e 8.6 sono successive e potrebbero segnalare funzioni deprecate. Nessuna delle tre è stata provata |
| MySQL | 8.4 LTS, 9.7 LTS | le query sono pensate per MySQL e MariaDB (JSON in LONGTEXT, nessuna sintassi specifica di un motore), ma nessuna versione di MySQL è stata provata |
| MariaDB | 10.11, 11.8 | non provate |

### Fuori supporto o vicine alla fine del supporto: da evitare

| Componente | Versione | Stato |
|---|---|---|
| PHP | 8.1 e precedenti | fuori supporto; l'installer le rifiuta |
| PHP | 8.2 | solo correzioni di sicurezza, **fino al 31/12/2026**; aggiorna a 8.4 o 8.5 |
| MySQL | 5.7 e 8.0 | fuori supporto (8.0 dal 30/04/2026) |
| MariaDB | 10.6 | supporto della comunità terminato il 06/07/2026 |

## Cosa include e licenze di terze parti

| Componente | Licenza | Dove |
|---|---|---|
| Zen Maru Gothic (font) | SIL OFL 1.1 | `assets/fonts/` (licenza inclusa) |
| QR Code Generator (Kazuhiko Arase) | MIT | `assets/js/vendor/qrcode.js` (attivazione 2FA) |
| Tiptap (editor) | MIT | compilato in `assets/js/editor.js` |
| mPDF (facoltativo, non incluso) | GPL-2.0-only | da aggiungere in `app/vendor/` per il modulo PDF |

## Licenza

LibreCMS è rilasciato con **licenza MIT** (file `LICENSE`). Chiunque può usarlo, modificarlo, distribuirlo e venderlo, anche per siti commerciali, purché mantenga l'avviso di copyright e la licenza. Il software è fornito «così com'è», senza garanzie. I componenti di terze parti elencati sopra mantengono le loro licenze.
