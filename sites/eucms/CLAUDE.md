# LibreCMS — istruzioni per Claude Code

Questo è un sito LibreCMS (PHP 8.2+, MySQL/MariaDB, nessun framework né Composer). Il proprietario del sito ti chiede di adattarlo alle sue esigenze.

## Regola principale: modifica solo le personalizzazioni

Gli aggiornamenti di LibreCMS (Sistema → Aggiornamento) **sostituiscono tutti i file del pacchetto**. Una modifica fatta direttamente sui file del CMS va persa al prossimo aggiornamento. Scrivi quindi solo qui:

| Cosa | Dove | Come funziona |
|---|---|---|
| Stile (colori, caratteri, spaziature) | `assets/css/custom.css` | Caricato dopo gli stili del tema, se esiste. |
| Modelli del sito (HTML delle pagine) | `app/custom/views/<percorso>.php` | Sostituisce la vista con lo stesso percorso. Per esempio `app/custom/views/site/home-podcast.php` prende il posto di `app/views/site/home-podcast.php`. |

Per cambiare un modello: copia l'originale da `app/views/...` nello stesso percorso sotto `app/custom/views/` e modifica la copia.

## Non toccare

- `app/config/` (credenziali del database, chiavi), `app/storage/` (cache, log, backup), `media/` (file caricati).
- `app/src/`, `app/migrations/`, `index.php` e le viste del pannello (`app/views/admin/`, `app/views/install/`): se serve davvero cambiarli, spiega al proprietario che la modifica andrà rifatta dopo ogni aggiornamento.
- Il database: i contenuti (pagine, articoli, episodi, menu) si cambiano dal pannello `/admin` o con l'API (`docs/API.md`), non con SQL.

## Regole per le viste

- Ogni valore stampato passa da `e()` (escaping HTML). Stampa senza `e()` solo i campi già ripuliti dal CMS, cioè quelli scritti con l'editor visuale (per esempio `$d['intro']` e il corpo delle pagine).
- Nessuno script o carattere da servizi esterni (CDN, Google Fonts, statistiche): il sito dichiara di non usare cookie di profilazione né tracciamento. Metti i file in `assets/`.
- Le variabili disponibili sono documentate nel commento `@var` in cima a ogni vista originale.

## Dopo ogni modifica

1. Controlla la sintassi: `php -l <file>`.
2. Spiega al proprietario quali file caricare via FTP (solo `assets/css/custom.css` e la cartella `app/custom/`).
3. Ricorda di svuotare la cache: pannello → Dashboard → Svuota cache.
