# Security audit — gianlucafaella CMS 0.1.0

Data: 2026-11-23 · Branch: `security-hardening` · Riferimenti: OWASP ASVS 5.0 (L2), OWASP Top 10, Cheat Sheet Series, WSTG.
Ambito: tutto il codice del repository (`app/`, `public/`, `bin/`, `editor/`, `tests/`). Test dinamici **solo in locale** (server PHP integrato + MariaDB); nessuna attività sul sito pubblico.

## Esito in breve

| Gravità | Individuate | Corrette | Residue |
|---|---|---|---|
| Critical | 0 | 0 | 0 |
| High | 0 | 0 | 0 |
| Medium | 5 | 5 | 0 |
| Low | 7 | 7 | 0 |
| Informational | 9 | — | 9 (vedi `SECURITY_RESIDUAL_RISKS.md`) |

Nessun bypass della 2FA, SQL injection, XSS eseguibile, esecuzione di codice via upload o compromissione dell'installer è stato trovato. I problemi rilevati indeboliscono le difese esistenti (limiti dei tentativi, sessioni, validazione degli URL, ripristino dei backup) o dipendono dalla configurazione dell'hosting.

Legenda verifica: **Verificato** = riprodotto con un test che falliva prima della correzione; **Da ispezione** = confermato leggendo il codice, non riproducibile nell'ambiente locale.

## Superfici di attacco esaminate

| Area | File principali | Esito |
|---|---|---|
| Front controller, routing, header | `public/index.php`, `Core/App.php`, `Core/Router.php`, `Core/Response.php` | SEC-05, SEC-12 |
| Sessioni, CSRF | `Core/Session.php`, `Core/Csrf.php`, `Controllers/Admin/Routes.php` | SEC-02, SEC-10 |
| Login, 2FA, ri-autenticazione | `Core/Auth.php`, `Core/Totp.php`, `Core/Crypto.php`, `Core/RateLimiter.php`, `Admin/AuthController.php`, `Admin/SecurityController.php` | SEC-01, SEC-02, SEC-10 |
| Autorizzazioni | tutti i controller admin, `Api/ApiController.php`, `Services/ApiTokens.php` | nessun problema |
| SQL | `Core/Database.php` e tutte le query (grep su interpolazioni) | nessun problema |
| XSS / output | viste `app/views/**`, `Core/HtmlCleaner.php`, `Admin/StructuredForm.php`, JS admin/editor | SEC-04 |
| Upload e media | `Core/MediaStore.php`, `Admin/MediaController.php`, `public/media/.htaccess` | SEC-07 |
| Installer | `Controllers/InstallController.php`, `Install/*`, `bin/setup.template.php`, `bin/make-install-token.php` | SEC-01 (token) |
| Aggiornamenti e backup | `Update/Release.php`, `Update/Updater.php`, `Update/Backup.php`, `Admin/SystemController.php` | SEC-03, SEC-09 |
| Configurazione web | `public/.htaccess`, `app/.htaccess`, `app/bootstrap.php` | SEC-06, SEC-07, SEC-11 |
| Importer WordPress | `Import/WxrImporter.php`, `bin/import-wxr.php` (solo CLI) | nessun problema (no XXE: nessun `LIBXML_NOENT`) |
| Dipendenze | `editor/package-lock.json` (Tiptap), nessun Composer | `npm audit`: 0 vulnerabilità |
| Segreti | storico git, `.gitignore` | nessun segreto versionato |

## Controlli verificati come corretti (nessuna modifica necessaria)

- Password Argon2id (`Crypto::hashPassword`), `password_verify`, rehash automatico; hash fittizio per utenti inesistenti (stesso tempo e stesso messaggio: nessuna enumerazione — testato).
- Sessioni: `use_strict_mode`, solo cookie, `HttpOnly`, `SameSite=Strict`, `Secure` in HTTPS (testato), rigenerazione ID dopo password e dopo 2FA, timeout di inattività 30 min, durata massima 12 h, salvataggio in `app/storage/sessions` (non nella `/tmp` condivisa).
- 2FA obbligatoria: `Auth::user()` richiede `auth=full` **e** `totp_enabled=1`; la sessione "solo password" non apre nessuna rotta admin né l'API (testato su 6 percorsi diretti). Segreto TOTP da `random_bytes(20)`, cifrato con XSalsa20-Poly1305, chiave in `app/config/secret.key` (fuori dal DB). Anti-replay con aggiornamento condizionale di `totp_last_step`. Codici di recupero 48 bit, hash bcrypt, monouso con `UPDATE … WHERE used_at IS NULL`. Reset 2FA e rigenerazione codici richiedono ri-autenticazione (password + 2FA). Nessuna procedura di recupero via email (quindi nessun bypass del secondo fattore).
- Token API: 256 bit, salvato solo lo SHA-256, scope in allowlist, scadenza, validi solo per utenti attivi con 2FA attiva (testato).
- SQL: PDO con `ATTR_EMULATE_PREPARES=false`, parametri ovunque; i soli frammenti dinamici sono costanti interne (nomi tabella/colonna da array fissi) o interi castati (`LIMIT/OFFSET`). Mass assignment impedito da allowlist (`EntryService::FIELDS`, `ENTRY_KEYS`, `PAGE_KEYS`, `StructuredForm` con schema).
- CSRF: token per sessione su ogni POST admin e installer, confronto `hash_equals`; logout solo via POST.
- Autorizzazione: `Sistema`, `Utenti`, `Impostazioni`, `Redirect`, `Registro` solo amministratori (controllo lato server, testato con ruolo editor e chiamate dirette); revisioni, token e media vincolati all'ID corretto; impossibile declassare/eliminare sé stessi o l'ultimo amministratore.
- XSS: escaping `e()` (htmlspecialchars ENT_QUOTES, UTF-8) in tutte le viste; HTML ricco ripulito con DOM + allowlist di tag/attributi/schemi (`HtmlCleaner`); JSON-LD con `JSON_HEX_TAG`; nessun `innerHTML`/`eval` nel JS; CSP `script-src 'self'` senza `unsafe-inline`.
- Upload: tipo da `finfo` (non dall'estensione), nome generato dal server, estensione derivata dal tipo reale, JPEG/PNG/WebP ricodificati con GD (rimozione EXIF e payload), limite 10 MB e 40 Mpx, PDF con magic number, PHP disattivato in `/media` (testato: PHP camuffato rifiutato, poliglotta GIF/PHP salvato come `.gif`).
- Installer: token monouso 192 bit (nel pacchetto solo il suo SHA-256), rate limit, CSRF, blocco definitivo con `installed.lock` (risposta 404 dopo l'installazione), verificatore eliminato a fine installazione; `setup.php` verifica lo SHA-256 dello ZIP, funziona solo in HTTPS e si autoelimina.
- Aggiornamenti: firma Ed25519 sul manifest, SHA-256 di ogni file, solo radici di codice ammesse, nessun percorso assoluto/`..`/backslash, niente downgrade, backup del DB e copia di ripristino prima di scrivere, manutenzione 503, ri-autenticazione obbligatoria.

## Vulnerabilità individuate

### SEC-01 — Limite dei tentativi aggirabile con richieste parallele · MEDIUM · Da ispezione

- **Componente**: `Core/Auth.php` (`attemptPassword`, `verifySecondFactor`), `Admin/AuthController.php` (`reauth`), `InstallController.php` (`post1`).
- **Causa**: schema "controlla (`tooMany`) → verifica → registra (`hit`)". N richieste simultanee leggono tutte lo stesso contatore sotto la soglia e vengono verificate tutte.
- **Sfruttamento**: richiede un hosting con più worker PHP (PHP-FPM/LiteSpeed, normale in produzione). Per la 2FA serve conoscere già la password.
- **Impatto**: ogni raffica parallela vale N tentativi invece di 5 per finestra di 15 minuti, quindi il brute force del codice TOTP (10⁶ combinazioni) diventa più rapido.
- **Gravità**: Medium. Indebolisce il secondo fattore, ma richiede la password e molte raffiche.
- **Correzione**: il tentativo viene registrato **prima** della verifica (`RateLimiter::hit()` è atomico, con lock esclusivo sul file) e la verifica avviene solo se il tentativo rientra nel limite. Nuovo evento di audit `2fa.blocked`.
- **Test**: `e2e-security` "dopo 5 codici errati anche un codice valido è bloccato" (comportamento sequenziale). La concorrenza non è riproducibile con il server di sviluppo a processo singolo.

### SEC-02 — Il cambio password non chiudeva le altre sessioni · MEDIUM · Verificato

- **Componente**: `Core/Auth.php`, `Admin/SecurityController.php::password()`.
- **Causa**: le sessioni attive restavano valide (fino a 12 h) dopo il cambio della password.
- **Sfruttamento**: un attaccante con una sessione rubata o lasciata aperta su un altro dispositivo continua a operare anche dopo che il proprietario ha cambiato password.
- **Impatto**: accesso amministrativo persistente.
- **Correzione**: alla login la sessione memorizza un'impronta `sha256(password_hash | totp_secret_enc)`, ricontrollata a ogni richiesta. Un cambio di password o di segreto 2FA invalida tutte le altre sessioni, mentre quella che ha eseguito il cambio viene aggiornata (`Auth::refreshFingerprint`).
- **Test**: `e2e-security` "SEC-02: le altre sessioni sono invalidate dal cambio password" (FALLIVA prima, risposta 200 → ora 303 verso il login).

### SEC-03 — Il ripristino di un backup inseriva HTML e URL senza sanificarli · MEDIUM · Verificato

- **Componente**: `Update/Backup.php::restore()`.
- **Causa**: le righe di `data.json` venivano inserite così come erano. Nessun passaggio da `HtmlCleaner`, nessun controllo su `gf_media.path`, sugli URL nei dati strutturati o sui redirect. Lo stesso valeva per le revisioni, poi ripristinabili tramite `EntryService::restore` senza nuova validazione.
- **Sfruttamento**: un amministratore ripristina un file manomesso, ad esempio scaricato o trasferito da un'altra macchina oppure alterato sullo spazio FTP.
- **Impatto**: HTML arbitrario sul sito pubblico (phishing, `meta refresh`, link `javascript:`), percorsi media fuori da `uploads/`. Gli script inline restano bloccati dalla CSP, che quindi limitava già l'impatto.
- **Correzione**: `Backup::sanitizeRow()` applica le stesse regole dell'editor a ogni riga: HTML ripulito, testo senza tag, URL in allowlist, canonical validati, percorsi media solo sotto `uploads/` con estensioni ammesse, redirect con origine e destinazione valide, revisioni ripulite. Una riga non riparabile annulla il ripristino. In più: limite di 200 MB per `data.json`, letto solo dopo averne controllato la dimensione, e copia dei media limitata alla dimensione dichiarata.
- **Test**: `tests/run.php` "Backup: …" (4 test che FALLIVANO prima); `e2e-package` ripristino reale ancora funzionante.

### SEC-04 — Schemi URL non validati nei link dei dati strutturati e delle impostazioni · MEDIUM · Verificato

- **Componente**: `Admin/StructuredForm.php::parse()` (usato da admin e API), `Admin/SettingsController.php` (`email_note_url`), viste `site/contact.php`, `site/downloads.php`, `site/entry.php`, `layouts/document.php`.
- **Causa**: i campi `url` delle pagine (download, documenti) e `email_note_url` venivano solo ripuliti dai tag. Un valore `javascript:…` finiva in un `href`.
- **Sfruttamento**: un utente con ruolo **editor**, o un token API con `content:write`, salva `javascript:` in un campo URL di una pagina pubblica.
- **Impatto**: XSS memorizzato al clic, bloccato oggi solo dalla CSP (`script-src 'self'` impedisce gli URL `javascript:`). Resta comunque una violazione del confine di privilegio editor → visitatori/amministratori se la CSP venisse allentata.
- **Correzione**: nuova funzione `safe_url()` (allowlist `http`, `https`, `mailto`, `tel` e URL relativi; ignora spazi e caratteri di controllo come in `java\tscript:`). È applicata in ingresso (form, API, impostazioni, ripristino) e in uscita nelle 5 viste con `href` dinamici (difesa in profondità).
- **Test**: `tests/run.php` 11 casi `safe_url`, "StructuredForm: url javascript: scartato" (FALLIVA prima).

### SEC-12 — HTTPS non imposto dall'applicazione · MEDIUM · Verificato

- **Componente**: `Core/App.php`.
- **Causa**: con `app.url` in HTTPS, una richiesta in HTTP veniva servita normalmente, compresi `/admin/login` e i form. L'HSTS protegge solo dopo la prima visita in HTTPS.
- **Sfruttamento**: un hosting che non forza il redirect a livello server e un utente su una rete ostile (Wi-Fi pubblico).
- **Impatto**: credenziali e cookie esposti in chiaro. Il cookie di sessione non viene emesso con `Secure` in HTTP.
- **Correzione**: `App::forceHttps()` risponde con un 301 verso l'URL **configurato** (mai verso l'header Host del client) quando il sito è configurato in HTTPS.
- **Test**: `tests/run.php` "HTTP → 301 verso HTTPS" (FALLIVA prima), "Sito configurato in HTTP: nessun redirect".

### SEC-05 — Open redirect nel redirect con slash finale · LOW · Verificato

- **Componente**: `Core/App.php::dispatch()`.
- **Causa**: il percorso decodificato veniva copiato nell'header `Location`. Con `GET /%5C2130706433` il sito rispondeva `301 Location: /\2130706433/`, che i browser interpretano come `//2130706433/`, cioè un altro host (IP in forma decimale).
- **Impatto**: un link `example.com/…` che porta a un sito esterno, utile per il phishing.
- **Correzione**: il percorso viene codificato per segmento (`encode_path`) e `\` diventa `%5C`.
- **Test**: `e2e-security` "SEC-05" (2 casi, FALLIVANO prima).

### SEC-06 — `display_errors` dipendente dal php.ini dell'hosting · LOW · Da ispezione

- **Componente**: `app/bootstrap.php`.
- **Causa**: le eccezioni erano già gestite senza stack trace, ma warning e notice PHP venivano mostrati se l'hosting ha `display_errors=On`.
- **Impatto**: divulgazione di percorsi del server.
- **Correzione**: `display_errors=0` fuori dalla CLI; errori scritti nel log privato `app/storage/logs/php-error.log`.
- **Test**: ispezione. Nessuna rotta genera warning su richiesta.

### SEC-07 — File statici e media serviti senza `nosniff` · LOW · Da ispezione

- **Componente**: `public/.htaccess`, `public/media/.htaccess`.
- **Causa**: gli header di sicurezza sono impostati da PHP, ma i file statici (in particolare GIF, AVIF e PDF caricati, conservati senza ricodifica) sono serviti direttamente da Apache.
- **Impatto**: un browser potrebbe interpretare per content sniffing un file poliglotta.
- **Correzione**: `X-Content-Type-Options: nosniff` per i file statici e per tutta `/media`.
- **Test**: non verificabile senza Apache. Procedura `curl` in `SECURITY_DEPLOYMENT.md`.

### SEC-08 — Eccezione HTTPS dell'API basata su `REMOTE_ADDR` · LOW · Da ispezione

- **Componente**: `Api/ApiController.php`.
- **Causa**: l'API accettava HTTP se `REMOTE_ADDR` era loopback, pensato solo per i test. Su hosting con proxy locale (es. nginx → Apache) tutte le richieste arrivano da `127.0.0.1`.
- **Impatto**: token Bearer accettati in chiaro e limite per IP condiviso tra tutti i client.
- **Correzione**: l'eccezione vale solo con il server di sviluppo di PHP (`PHP_SAPI === 'cli-server'`).

### SEC-09 — Archivi ZIP letti in memoria prima dei controlli di dimensione · LOW · Verificato

- **Componente**: `Update/Updater.php::verify()`, `Update/Backup.php::restore()`.
- **Causa**: `manifest.json` e `data.json` venivano decompressi interamente prima di controllarne firma e dimensione.
- **Impatto**: uno ZIP "bomba" caricato da un amministratore esaurisce la memoria (DoS).
- **Correzione**: dimensioni controllate con `statName()` prima della lettura (manifest ≤ 1 MB, singolo file ≤ 50 MB, totale ≤ 200 MB, `data.json` ≤ 200 MB).
- **Test**: `tests/run.php` "Aggiornamento: manifest sovradimensionato rifiutato" (FALLIVA prima).

### SEC-10 — Token CSRF non rinnovato al cambio di privilegio · LOW · Verificato

- **Componente**: `Core/Auth.php::completeLogin()`.
- **Causa**: il token CSRF ottenuto prima del login restava valido dopo l'accesso completo.
- **Impatto**: un token esposto in fase anonima resterebbe utilizzabile nella sessione autenticata.
- **Correzione**: il token viene rigenerato a ogni login completato.
- **Test**: `e2e-security` "SEC-10" (FALLIVA prima).

### SEC-11 — Nessun divieto generale di eseguire altri file PHP nella document root · LOW · Da ispezione

- **Componente**: `public/.htaccess`.
- **Causa**: oltre a `index.php` qualunque file `.php` presente in `public_html` sarebbe eseguibile (ad esempio file dimenticati o copie di prova).
- **Correzione**: regola che risponde 403 a ogni `.php`/`.phtml`/`.phar` diverso da `index.php` e `setup.php`. Emulazione aggiornata in `tests/router-package.php`.
- **Test**: `e2e-package` (installazione via `setup.php` e sito ancora funzionanti con la nuova regola).

## Osservazioni informative (non vulnerabilità)

Dettaglio e mitigazioni in `SECURITY_RESIDUAL_RISKS.md`:

- I-1 blocco per account (5 tentativi in 15 minuti) sfruttabile per impedire l'accesso all'amministratore;
- I-2 sanificatore HTML proprietario invece di HTML Purifier;
- I-3 PDF, GIF e AVIF conservati senza ricodifica;
- I-4 regole `.htaccess` verificabili solo sul server reale;
- I-5 analisi statica PHPStan/Psalm/Semgrep non eseguita;
- I-6 limite per IP dietro CDN;
- I-7 sicurezza della chiave di firma sul PC;
- I-8 sessioni dell'installer abbandonate contengono la password del DB fino alla pulizia;
- I-9 privilegi DDL dell'utente database.
