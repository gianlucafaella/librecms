# Checklist di sicurezza

✅ superato (verificato con test o ispezione) · ⚠️ non verificabile in locale (da controllare sul server) · ❌ non superato

## Autenticazione e 2FA
- ✅ Password Argon2id, verifica con `password_verify`, rehash automatico
- ✅ Nessuna enumerazione utenti (stesso messaggio e tempo di risposta simile)
- ✅ Rate limiting persistente su IP e account (login, 2FA, ri-autenticazione, installer)
- ✅ Limite dei tentativi resistente a richieste parallele (SEC-01; concorrenza ⚠️ verificabile solo in staging)
- ✅ 2FA obbligatoria; la sessione pre-2FA non accede a nessuna rotta admin né all'API
- ✅ Segreto TOTP casuale, cifrato a riposo, chiave fuori dal database
- ✅ Finestra ±30 s, anti-replay, codici di recupero monouso e con hash
- ✅ Reset 2FA, codici e token solo dopo ri-autenticazione (password + 2FA)
- ✅ Nessuna procedura di recupero che aggiri il secondo fattore
- ✅ Nessuna credenziale nel codice o nel repository

## Sessioni
- ✅ Strict mode, rigenerazione ID dopo password e dopo 2FA (anti session fixation)
- ✅ Cookie HttpOnly, SameSite=Strict, Secure in HTTPS
- ✅ Timeout di inattività 30 min, durata massima 12 h
- ✅ Logout distrugge la sessione
- ✅ Cambio password e reset 2FA invalidano le altre sessioni (SEC-02)
- ✅ Token CSRF rinnovato al login (SEC-10)

## Input, output, SQL
- ✅ Query parametrizzate ovunque, nessuna concatenazione di input
- ✅ Allowlist dei campi (nessun mass assignment)
- ✅ Escaping contestuale in tutte le viste
- ✅ HTML ricco ripulito ad allowlist (DOM, non regex)
- ✅ Schemi URL in allowlist per tutti gli `href` dinamici (SEC-04)
- ✅ CSRF su ogni POST; logout solo via POST
- ✅ Nessun open redirect (SEC-05, `next` della ri-autenticazione)
- ✅ Nessun SSRF dagli utenti del CMS (le sole richieste HTTP in uscita sono le auto-verifiche dell'installer verso il proprio host)
- ✅ XML importato senza entità esterne

## Autorizzazioni
- ✅ Controllo lato server su ogni rotta (deny by default: senza sessione completa → login)
- ✅ Funzioni di sistema, utenti, impostazioni, redirect e registro solo per amministratori
- ✅ Impossibile modificare sé stessi o l'ultimo amministratore
- ✅ Token API con scope e solo per utenti con 2FA attiva

## Upload e file
- ✅ Tipo da `finfo`, estensione dal tipo reale, nome casuale, limite di dimensione e di pixel
- ✅ Immagini ricodificate (rimozione di EXIF e payload)
- ✅ Nessuna esecuzione PHP in `/media` (emulazione testata; ⚠️ da confermare su Apache con il `curl` del documento di deploy)
- ✅ Header `nosniff` sui file statici (⚠️ applicato da `.htaccess`, da verificare sul server)
- ✅ Nessun path traversal (percorsi media, backup, aggiornamenti)

## Installer e aggiornamenti
- ✅ Token monouso a 192 bit, nel pacchetto solo il suo hash
- ✅ Installer bloccato definitivamente dopo il completamento; configurazione esistente non sovrascrivibile
- ✅ `setup.php` verifica l'impronta dello ZIP, funziona solo in HTTPS e si autoelimina
- ✅ Aggiornamenti firmati Ed25519 con SHA-256 di ogni file, nessun downgrade, solo radici di codice
- ✅ Limiti contro gli ZIP bomba (SEC-09); nessun symlink creato dall'estrazione
- ✅ Backup del DB e copia di ripristino prima di ogni aggiornamento
- ✅ Backup ripristinati ripuliti e validati (SEC-03)

## Configurazione e hosting
- ✅ `display_errors` forzato off, nessuno stack trace pubblico (SEC-06)
- ✅ HTTPS imposto dall'applicazione, HSTS in HTTPS (SEC-12)
- ✅ CSP senza `unsafe-inline`, anti-clickjacking, `nosniff`, `Referrer-Policy`
- ⚠️ Blocco HTTP di `app/`, `.git`, `*.zip`, `*.json`, `*.log` e di PHP diretto: dipende dal supporto `.htaccess` del provider (l'installer verifica `app/` e `/media`)
- ⚠️ Permessi dei file sul server reale
- ⚠️ Privilegi minimi dell'utente database (configurazione del pannello)

## Dipendenze e supply chain
- ✅ `npm audit` 0 vulnerabilità (Tiptap, solo in fase di build)
- ✅ Nessuna dipendenza PHP esterna
- ✅ Pacchetto ZIP senza test, tool di sviluppo, segreti o file `.git` (e2e-package)
- ⚠️ PHPStan / Psalm / Semgrep non eseguiti (richiedono download)

## Log e dati
- ✅ Audit di login riusciti e falliti, blocchi, 2FA fallite e bloccate, cambi password, utenti, token, aggiornamenti, backup
- ✅ Nessuna password, codice TOTP, segreto, token o credenziale DB nei log
- ✅ Backup salvati in `app/storage/backups` (non pubblici), senza utenti né token
