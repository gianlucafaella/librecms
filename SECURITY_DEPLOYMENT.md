# Configurazione sicura su hosting condiviso (PHP 8.4+)

Complementare a `INSTALLAZIONE.md`. Nessuno di questi punti richiede SSH o accessi da amministratore del server.

## 1. Prima dell'installazione

- Certificato HTTPS attivo. L'installer si blocca senza HTTPS; dopo l'installazione il CMS reindirizza da solo HTTP → HTTPS.
- PHP 8.4+ dal pannello. Nelle impostazioni PHP del provider: `display_errors = Off` (il CMS lo forza comunque), `expose_php = Off` se disponibile, `upload_max_filesize ≥ 10M`.
- Database dedicato con un utente dedicato, usato solo da questo sito.
- `CREDENZIALE-INSTALLAZIONE.txt` **non** va caricato sul server.

## 2. Struttura consigliata

Se il pannello lo consente, la cartella `app/` va **fuori** da `public_html` (accanto). Così codice, configurazione, chiavi, sessioni, log e backup non dipendono dalle regole `.htaccess`. Altrimenti `app/` resta protetta da `app/.htaccess` e dalle regole di `public_html/.htaccess`, verificate dall'installer.

## 3. Permessi

| Percorso | Permessi |
|---|---|
| cartelle | 755 (750 per `app/storage/*`) |
| file del codice | 644 |
| `app/config/config.php`, `app/config/secret.key` | 600 o 640 (il CMS imposta 640/600 alla creazione) |
| `public_html/media/uploads` | 755, scrivibile da PHP |

Nessun file o cartella con permessi 777.

## 4. Verifiche dopo l'installazione (da PC)

Sostituisci `https://tuodominio.it`. Ogni comando deve dare il risultato indicato:

```powershell
curl.exe -s -o NUL -w "%{http_code}`n" https://tuodominio.it/app/config/config.php      # 403 (o 404 se app/ è fuori)
curl.exe -s -o NUL -w "%{http_code}`n" https://tuodominio.it/app/storage/logs/error.log   # 403 / 404
curl.exe -s -o NUL -w "%{http_code}`n" https://tuodominio.it/.git/config                  # 403 / 404
curl.exe -s -o NUL -w "%{http_code}`n" https://tuodominio.it/app/manifest.json            # 403 / 404
curl.exe -s -o NUL -w "%{http_code}`n" https://tuodominio.it/qualcosa.zip                 # 403
curl.exe -s -o NUL -w "%{http_code}`n" https://tuodominio.it/prova.php                    # 403
curl.exe -s -o NUL -w "%{http_code}`n" https://tuodominio.it/install/                     # 404
curl.exe -s -o NUL -w "%{http_code} %{redirect_url}`n" http://tuodominio.it/admin/login   # 301 https://tuodominio.it/admin/login
curl.exe -sI https://tuodominio.it/ | findstr /I "strict-transport content-security x-frame x-content-type referrer"
curl.exe -sI https://tuodominio.it/assets/css/site.css | findstr /I "x-content-type"     # nosniff
```

Verifiche nel browser:
- `/admin/login`: il cookie `gf_sid` deve risultare `Secure`, `HttpOnly`, `SameSite=Strict` (Strumenti per sviluppatori → Application → Cookies).
- `setup.php` non deve più esistere in `public_html`.

Se una risposta non coincide (es. 200 su un file riservato) il provider non applica il `.htaccess`. In quel caso sposta `app/` fuori da `public_html` e contatta l'assistenza.

## 5. Header di sicurezza

Impostati dal CMS su ogni pagina:
- `Content-Security-Policy` senza `unsafe-inline`;
- `X-Frame-Options: DENY` e `frame-ancestors 'none'`;
- `X-Content-Type-Options: nosniff`;
- `Referrer-Policy: strict-origin-when-cross-origin`;
- `Permissions-Policy`;
- `Strict-Transport-Security: max-age=31536000` (solo in HTTPS).

I file statici ricevono `nosniff` dal `.htaccess`. `includeSubDomains`/`preload` per HSTS vanno aggiunti solo quando tutti i sottodomini sono in HTTPS.

## 6. Proxy e CDN (Cloudflare o simili)

- Se l'HTTPS termina sul proxy e PHP vede la connessione come HTTP, imposta `'trust_proxy' => true` in `app/config/config.php`. Fallo **solo** se il server è raggiungibile esclusivamente dal proxy, perché l'header `X-Forwarded-Proto` è falsificabile.
- Il limite dei tentativi usa l'IP visto da PHP (`REMOTE_ADDR`). Dietro una CDN tutti i visitatori possono condividere pochi IP: per l'area `/admin` preferisci un bypass della cache o una regola di accesso dedicata.

## 7. Database: minimo privilegio

- L'installazione e gli aggiornamenti con migrazioni richiedono CREATE, ALTER, INDEX, DROP, REFERENCES.
- Per il funzionamento ordinario bastano SELECT, INSERT, UPDATE, DELETE.
- Se il pannello lo permette, dopo l'installazione restringi l'utente ai quattro privilegi DML e riabilita temporaneamente i DDL solo prima di installare un aggiornamento che contiene migrazioni (indicato nelle note di rilascio).
- Mai usare l'utente principale dell'hosting.

## 8. Operatività

- **Backup**: crea, scarica e poi elimina dal server i backup in **Sistema** (contengono tutti i contenuti). Ripristina solo file prodotti da questo CMS e di provenienza nota.
- **Aggiornamenti**: solo pacchetti firmati con la tua chiave (`%USERPROFILE%\.gianlucafaella-cms\release-signing.key`). Tieni una copia offline della chiave e proteggi il PC (cifratura del disco, account con password).
- **Token API**: scope minimi e scadenza (30/90 giorni). Revocali da **Sicurezza** quando non servono.
- **Registro attività**: controlla periodicamente `login.failed`, `login.blocked`, `2fa.failed`, `2fa.blocked`, `update.*`, `backup.*`.
- **Log**: `app/storage/logs/` contiene messaggi d'errore senza password né segreti. Svuotalo periodicamente.
