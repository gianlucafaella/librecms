# Rischi residui

Nessun rischio residuo di gravità Critical, High o Medium. Restano le seguenti osservazioni, in ordine di priorità.

| # | Rischio | Priorità | Mitigazione consigliata |
|---|---|---|---|
| I-4 | Le protezioni HTTP di `app/`, dei file riservati, di PHP diretto e l'header `nosniff` sui file statici dipendono dal fatto che il provider applichi `.htaccess`. Non sono verificabili in locale. | Alta (da fare al deploy) | Eseguire i `curl` di `SECURITY_DEPLOYMENT.md` §4. Preferire `app/` fuori da `public_html`. |
| I-7 | Chi controlla la chiave di firma sul PC può distribuire aggiornamenti (cioè codice) al sito. | Alta | Disco cifrato, account Windows con password, copia offline della chiave. In caso di furto: nuova chiave e sostituzione di `app/config/release.pub` via FTP. |
| I-1 | Il blocco per account (5 tentativi in 15 min) permette a chi conosce l'email amministrativa di impedirne temporaneamente l'accesso (DoS mirato). Compromesso scelto per bloccare il brute force distribuito. | Media | Email di accesso non pubblica (diversa da quella dei contatti). In caso di blocco, attendere 15 min o eliminare `app/storage/ratelimit/*.json` via FTP. |
| I-2 | La sanificazione HTML usa un componente proprietario (DOM + allowlist, testato) invece di una libreria esterna come HTML Purifier. | Media | La CSP senza `unsafe-inline` resta come seconda barriera. Possibile integrare HTML Purifier (richiede di aggiungere una dipendenza al pacchetto). |
| I-6 | Dietro CDN/proxy il limite per IP vede gli IP del proxy; con `trust_proxy` attivo su un server raggiungibile direttamente, `X-Forwarded-Proto` è falsificabile. | Media (solo con CDN) | Seguire `SECURITY_DEPLOYMENT.md` §6. |
| I-5 | Analisi statica (PHPStan/Psalm) e SAST (Semgrep) non eseguite: richiedono il download degli strumenti. Eseguiti solo `php -l`, ricerche mirate e revisione manuale completa. | Media | Eseguirle in una prossima sessione, previa autorizzazione al download. |
| I-9 | L'utente del database ha privilegi DDL (CREATE/ALTER/DROP) necessari alle migrazioni: un'eventuale SQL injection futura avrebbe più margine. | Bassa | Restringere ai privilegi DML dopo l'installazione (§7 del deploy). |
| I-3 | PDF, GIF e AVIF vengono conservati senza ricodifica: un PDF può contenere JavaScript eseguito da alcuni lettori PDF. Caricabili solo da utenti autenticati con 2FA. | Bassa | Caricare solo PDF di provenienza propria. `nosniff` impedisce interpretazioni diverse dal tipo dichiarato. |
| I-8 | Le sessioni di un'installazione abbandonata (`app/storage/sessions`) contengono la password del database finché PHP non le pulisce. La cartella non è accessibile dal web. | Bassa | Dopo l'installazione svuotare `app/storage/sessions` via FTP se l'installazione era stata interrotta. |
| — | HSTS senza `includeSubDomains`/`preload`; nessun report CSP. | Bassa | Valutare dopo il passaggio di tutti i sottodomini a HTTPS. |
| — | Il rate limiter usa file con `flock`: su storage di rete (NFS) il lock può essere meno affidabile. | Bassa | Accettabile su hosting condiviso standard. |

## Giudizio finale

**PRONTO CON RISCHI DOCUMENTATI.**

Il codice non presenta vulnerabilità aperte di gravità Critical, High o Medium tra quelle individuabili con la revisione completa e i test eseguiti. La messa in produzione resta condizionata alle verifiche sul server reale (I-4), che l'ambiente locale non può sostituire, e alla protezione della chiave di firma (I-7). Questo non equivale a dichiarare il software sicuro al 100%.
