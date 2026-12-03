# API contenuti — `/api/v1`

L'API consente a Claude Code (o a uno script) di leggere e modificare **i contenuti** del sito: articoli, lavori del portfolio, progetti, pagine e media.
Non dà accesso a codice, impostazioni, utenti o sicurezza: quelle restano solo nell'area `/admin` con 2FA.

## Configurazione sul PC

1. Accedi a `/admin` → **Sicurezza** → **Token API (Claude Code)**.
2. Scegli un nome (es. "Claude Code – PC studio"), i permessi e la scadenza. Per crearlo serve la conferma con password + 2FA.
3. Copia il token (`gfk_…`): viene mostrato **una sola volta**, nel database resta solo l'hash.
4. Salvalo come variabile d'ambiente utente (mai in file del repository):

```powershell
setx GF_API_URL "https://tuodominio.it"
setx GF_API_TOKEN "gfk_..."
```

Riapri il terminale / Claude Code perché le variabili siano visibili. Per revocare un token: stessa pagina → **Revoca** (effetto immediato).

## Regole generali

- Autenticazione: header `Authorization: Bearer $GF_API_TOKEN`.
- Solo HTTPS (tranne `localhost` in sviluppo). Risposte JSON UTF-8, mai in cache.
- Limiti: 600 richieste ogni 10 minuti per token; dopo 20 richieste non autorizzate dallo stesso IP, blocco di 15 minuti.
- Permessi (scope): `content:read` (sempre incluso), `content:write` (crea/modifica/elimina contenuti e pagine), `media:write` (upload e testo alternativo).
- Il token agisce come l'utente che l'ha creato: se l'utente viene disattivato, eliminato o la sua 2FA viene reimpostata, il token smette di funzionare.
- Ogni modifica crea una **revisione** dello stato precedente e compare nel **Registro attività** con la dicitura `(API: nome token)`.
- L'HTML (`body`, campi HTML delle pagine) viene ripulito con la stessa allowlist dell'editor: niente script, attributi `on*`, link `javascript:`.
- Campi sconosciuti → errore 422 con l'elenco dei campi ammessi (utile per accorgersi di errori di battitura).
- Date (`published_at`) nel fuso del sito (Europe/Rome), formato `YYYY-MM-DD HH:MM:SS` oppure ISO 8601 con offset. Una data futura con `status: "published"` programma la pubblicazione.

Errori:

```json
{ "error": { "code": "validation", "message": "Dati non validi.", "details": ["Il titolo è obbligatorio."] } }
```

| HTTP | code | Significato |
|---|---|---|
| 400 | `invalid_json`, `missing_file` | Corpo non valido |
| 401 | `unauthorized` | Token mancante, errato, scaduto o revocato |
| 403 | `insufficient_scope`, `https_required` | Permesso mancante / richiesta non HTTPS |
| 404 | `not_found` | Risorsa inesistente |
| 405 | `method_not_allowed` | Metodo non previsto |
| 413 | `too_large` | Corpo JSON oltre 2 MB |
| 422 | `validation`, `unknown_fields`, `invalid_type`, `upload_rejected` | Dati non accettati |
| 429 | `rate_limited`, `too_many_attempts` | Troppe richieste |

## Endpoint

| Metodo | Percorso | Scope | Descrizione |
|---|---|---|---|
| GET | `/api/v1` | read | Utente, permessi del token, tipi di contenuto |
| GET | `/api/v1/entries?type=&status=&q=&limit=&offset=` | read | Elenco (senza `body`). `type`: `post`, `portfolio`, `project`. `status`: `draft`, `published` (online), `scheduled`. Max 100 per pagina |
| GET | `/api/v1/entries/{id}` | read | Contenuto completo con `body`, SEO, `data`, `tags`, `url`, `preview_url` |
| POST | `/api/v1/entries` | write | Crea (richiede `type` e `title`; default bozza) → 201 |
| PATCH | `/api/v1/entries/{id}` | write | Aggiornamento parziale: solo i campi inviati cambiano |
| DELETE | `/api/v1/entries/{id}` | write | Eliminazione **definitiva** (revisioni comprese); se era online l'URL risponde 410 |
| GET | `/api/v1/entries/{id}/revisions` | read | Ultime 50 revisioni |
| POST | `/api/v1/entries/{id}/revisions/{rev}/restore` | write | Ripristina una revisione (lo slug attuale non cambia) |
| GET | `/api/v1/pages` | read | Elenco pagine |
| GET | `/api/v1/pages/{id o slug}` | read | Pagina completa con `data` strutturata |
| PATCH | `/api/v1/pages/{id o slug}` | write | Aggiornamento parziale |
| GET | `/api/v1/media?q=` | read | Libreria media |
| POST | `/api/v1/media` | media | Upload multipart: campo `file`, opzionali `alt`, `title` → 201 |
| PATCH | `/api/v1/media/{id}` | media | Aggiorna `alt` / `title` |

### Campi dei contenuti

`title`, `slug` (generato dal titolo se vuoto), `excerpt`, `body` (HTML), `status` (`draft`|`published`), `published_at`, `featured` (bool), `sort` (int),
`cover_media_id` (id di un media o `null`), `seo_title`, `seo_description` (max 320, consigliati 160), `canonical`, `noindex` (bool),
`tags` (array o stringa separata da virgole; solo articoli), `data` (portfolio/progetti: `client`, `year`, `stack` array, `url` http/https).

Cambiare lo `slug` di un contenuto online crea automaticamente un redirect 301 dal vecchio URL.

### Pagine

Campi: `title`, `slug` (non modificabile per le pagine di sistema), `body` (solo pagine con template `page`), `status` (la home è sempre pubblicata),
`in_menu`, `sort`, `seo_title`, `seo_description`, `canonical`, `noindex`, `data`.

`data` segue la **struttura già esistente** della pagina (leggila prima con GET): si possono inviare solo le chiavi presenti, quelle omesse restano invariate.
Liste di testo = array di stringhe; liste di oggetti (es. esperienze del CV) = array completo che sostituisce il precedente.

## Esempi (PowerShell, `curl.exe`)

```powershell
$h = @{ Authorization = "Bearer $env:GF_API_TOKEN" }

# Bozze del blog
Invoke-RestMethod "$env:GF_API_URL/api/v1/entries?type=post&status=draft" -Headers $h

# Nuova bozza
$body = @{ type = "post"; title = "Titolo"; body = "<p>Testo</p>"; tags = @("sicurezza") } | ConvertTo-Json
Invoke-RestMethod "$env:GF_API_URL/api/v1/entries" -Method Post -Headers $h -ContentType "application/json; charset=utf-8" -Body ([Text.Encoding]::UTF8.GetBytes($body))

# Pubblica
Invoke-RestMethod "$env:GF_API_URL/api/v1/entries/42" -Method Patch -Headers $h -ContentType "application/json" -Body '{"status":"published"}'

# Upload immagine
curl.exe -H "Authorization: Bearer $env:GF_API_TOKEN" -F "file=@foto.jpg" -F "alt=Descrizione" "$env:GF_API_URL/api/v1/media"
```

## Indicazioni per Claude Code

- Leggi sempre il contenuto (GET) prima di modificarlo e invia con PATCH **solo** i campi da cambiare.
- Crea nuovi contenuti come **bozza** e lascia l'URL `preview_url` all'utente (richiede login in `/admin`): pubblica solo su conferma esplicita.
- Non usare DELETE senza conferma esplicita: è definitivo. Per annullare una modifica usa le revisioni.
- Per le pagine strutturate non inventare chiavi in `data`: usa quelle restituite da GET.
- Non scrivere mai il token in file del progetto, nei commit o nell'output.
