# Correzioni di sicurezza — branch `security-hardening`

Ogni correzione è minima e circoscritta. Nessuna modifica allo schema del database, nessuna nuova dipendenza, compatibilità PHP 8.4+ / MySQL / hosting condiviso invariata.

| ID | Gravità | File modificati | Modifica |
|---|---|---|---|
| SEC-01 | Medium | `app/src/Core/Auth.php`, `app/src/Controllers/Admin/AuthController.php`, `app/src/Controllers/InstallController.php` | Tentativo registrato con `RateLimiter::hit()` **prima** della verifica (login: IP + account; 2FA; ri-autenticazione; token dell'installer). Evento audit `2fa.blocked`. |
| SEC-02 | Medium | `app/src/Core/Auth.php`, `app/src/Controllers/Admin/SecurityController.php` | Impronta `sha256(password_hash \| totp_secret_enc)` in sessione, verificata da `Auth::user()`. `Auth::refreshFingerprint()` dopo il cambio della propria password. |
| SEC-03 | Medium | `app/src/Update/Backup.php`, `app/src/Admin/StructuredForm.php` | `Backup::sanitizeRow()` su ogni riga ripristinata; `StructuredForm::sanitize()` per i JSON senza schema; limiti di dimensione su `data.json` e sui media estratti. |
| SEC-04 | Medium | `app/src/helpers.php`, `app/src/Admin/StructuredForm.php`, `app/src/Controllers/Admin/SettingsController.php`, `app/views/site/contact.php`, `app/views/site/downloads.php`, `app/views/site/entry.php`, `app/views/layouts/document.php` | Nuova `safe_url()` (allowlist di schemi) applicata in ingresso e in uscita sugli `href`. |
| SEC-12 | Medium | `app/src/Core/App.php` | `App::forceHttps()`: 301 verso l'URL HTTPS configurato. |
| SEC-05 | Low | `app/src/helpers.php`, `app/src/Core/App.php` | `encode_path()` nel `Location` del redirect con slash finale. |
| SEC-06 | Low | `app/bootstrap.php` | `display_errors=0` (fuori dalla CLI), `log_errors=1`, log in `app/storage/logs/php-error.log`. |
| SEC-07 | Low | `public/.htaccess`, `public/media/.htaccess` | `X-Content-Type-Options: nosniff` per i file statici e per `/media`. |
| SEC-08 | Low | `app/src/Controllers/Api/ApiController.php` | Eccezione HTTP dell'API limitata al server di sviluppo (`cli-server`). |
| SEC-09 | Low | `app/src/Update/Updater.php`, `app/src/Update/Backup.php` | `statName()` prima di leggere `manifest.json`, i file del pacchetto e `data.json`. |
| SEC-10 | Low | `app/src/Core/Auth.php` | Token CSRF rigenerato in `completeLogin()`. |
| SEC-11 | Low | `public/.htaccess`, `tests/router-package.php` | 403 per ogni file PHP diverso da `index.php` / `setup.php`. |

## Test aggiunti

- `tests/run.php`: sezione "Hardening" (20 test: `safe_url`, `encode_path`, `StructuredForm`, `Backup::sanitizeRow`, `App::forceHttps`, ZIP sovradimensionato). È eseguita anche dalla build.
- `tests/e2e-security.php` (nuovo, 35 controlli negativi): header e cookie, open redirect, enumerazione utenti, sessione parziale pre-2FA, blocco 2FA, rotazione CSRF, invalidazione sessioni, `next` della ri-autenticazione, autorizzazioni dell'editor, token API di utenti senza 2FA, upload camuffati, PHP in `/media`.

## Effetti sul comportamento

- Dopo il deploy le sessioni admin già aperte vengono chiuse una volta (non hanno ancora l'impronta): basta rifare il login.
- Una password corretta seguita da 2FA mai completata conta come tentativo per quell'account. Il contatore si azzera al primo accesso completo.
- Un backup con percorsi media o redirect non validi viene rifiutato per intero, senza modifiche al database.
- Prestazioni: un `hash('sha256')` in più per ogni richiesta admin e una scrittura del rate limiter per ogni tentativo di login. Impatto trascurabile; il sito pubblico è invariato, a parte un confronto di stringhe.
