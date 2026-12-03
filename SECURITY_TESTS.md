# Test di sicurezza

Ambiente: Windows, PHP 8.4 portatile (`tools/php`), MariaDB locale (porta 3307), server integrato `php -S localhost:8080`. Solo dati e credenziali di prova, creati e rimossi dai test stessi. Nessun test sul sito pubblico.

## Risultati (2026-11-23, branch `security-hardening`)

| Suite | Comando | Controlli | Esito |
|---|---|---|---|
| Unit + hardening | `tools\php\php.exe tests\run.php` | 55 (di cui 20 nuovi) | tutti superati |
| Sicurezza e2e (nuova) | `tools\php\php.exe tests\e2e-security.php http://localhost:8080` | 35 | tutti superati |
| Area admin e2e | `tools\php\php.exe tests\e2e-admin.php http://localhost:8080` | 37 | tutti superati |
| API e2e | `tools\php\php.exe tests\e2e-api.php http://localhost:8080` | 41 | tutti superati |
| Pacchetto, installer, aggiornamenti, backup | `tools\php\php.exe tests\e2e-package.php` | 38 | tutti superati |
| Lint PHP | `php -l` su 110 file | 110 | 0 errori |
| Dipendenze JS | `npm audit --omit=dev` in `editor/` | — | 0 vulnerabilità |
| Segreti nel repository | `git ls-files` + ricerca di pattern nello storico | — | nessun segreto |

## Riproduzione delle vulnerabilità (test falliti prima della correzione)

Eseguiti sul codice originale prima di ogni modifica:

```
tests/run.php        → 7 FALLITI: StructuredForm url javascript:, Backup (4), HTTP→HTTPS, manifest sovradimensionato
tests/e2e-security   → 4 FALLITI: SEC-05 ×2 (Location: /\2130706433/ e /\\evil/), SEC-10 (CSRF non rinnovato),
                        SEC-02 (sessione B ancora 200 dopo il cambio password)
```

Dopo le correzioni tutte le suite sopra sono verdi, comprese le regressioni (admin, API, pacchetto).

## Copertura delle aree critiche

| Area | Test negativi |
|---|---|
| Login | password errata, utente inesistente (stesso messaggio), POST senza CSRF, blocco dopo 5 tentativi (unit rate limiter) |
| 2FA | sessione "solo password" respinta su `/admin`, `/admin/sistema`, `/admin/utenti`, `/admin/security`, download backup e POST backup; codice errato; replay dello stesso TOTP; blocco dopo 5 errori anche con codice valido; codice di recupero monouso; API inaccessibile a utenti senza 2FA |
| Sessioni | logout, invalidazione delle altre sessioni al cambio password, rotazione CSRF, cookie HttpOnly/SameSite |
| Autorizzazioni | editor → 403 su sistema, utenti, impostazioni, redirect, registro, backup e cambio ruolo di altri utenti; scope dei token API (e2e-api) |
| Redirect | `/\host`, `/\\host`, `next=//evil` nella ri-autenticazione |
| XSS | sanificatore HTML (script, eventi, `javascript:`, iframe, style), `safe_url` (11 casi), dati strutturati, righe di backup |
| Upload | file PHP con content-type falso rifiutato, poliglotta GIF/PHP salvato come immagine con nome casuale, `/media/*.php` → 403 |
| Installer | token errato e limite tentativi, installer bloccato dopo il completamento (e2e-package/e2e-install) |
| Aggiornamenti | firma non valida, file alterato, percorso non ammesso, downgrade, manifest sovradimensionato (e2e-package + unit) |
| Backup | ripristino reale (e2e-package), righe ostili ripulite o rifiutate (unit) |

## Test non eseguiti o non eseguibili in locale

| Test | Motivo | Come verificarlo |
|---|---|---|
| Concorrenza del rate limiter (SEC-01) | il server integrato di PHP elabora una richiesta alla volta | ispezione del codice; in staging con PHP-FPM inviando 20 codici 2FA in parallelo: al massimo 5 devono rispondere "Codice non valido" |
| Regole `.htaccess` reali (403 su `app/`, file riservati, PHP diretto, `nosniff`) | Apache/LiteSpeed non disponibile in locale; `tests/router-package.php` ne emula solo le regole di accesso | comandi `curl` in `SECURITY_DEPLOYMENT.md`; l'installer verifica `app/` e `/media` con richieste HTTP reali |
| `display_errors` sull'hosting | dipende dal php.ini del provider | `SECURITY_DEPLOYMENT.md` |
| PHPStan / Psalm / Semgrep | richiedono il download degli strumenti, non autorizzato in questa sessione | eseguibili su richiesta |
| `composer audit` | il progetto non usa Composer | — |
| Fuzzing / scansioni dinamiche estese | esclusi per scelta: solo test mirati in locale | eventualmente OWASP ZAP in staging |
