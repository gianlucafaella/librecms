# LibreCMS 0.3.0 — piano (ramo `eu-cms`)

Decisioni dell'utente (2026-12-02): builder a blocchi proprio (JSON, JS vanilla, compatibile con la CSP), nuova edizione **Negozio** nell'installer, email con **SMTP integrato + OAuth2 per Microsoft 365 e Gmail**, negozio completo nella prima versione (varianti, prodotti digitali, spedizioni e IVA, coupon e account cliente).

L'ordine segue le dipendenze: le aree attivabili servono al negozio, le email servono agli ordini.

| Fase | Contenuto | Verifica |
|---|---|---|
| A. Aree attivabili (punto 3) ✅ | `Edition` passa da una sola edizione a più **aree** (`portfolio`, `blog`, `podcast`, `shop`); pannello «Aree» per accenderle dopo l'installazione; `Starter` crea solo pagine e voci di menu **mancanti** (mai sovrascrive); migrazioni dei moduli dell'area. Migrazione che converte `edition` → `areas`. | e2e: attivo il blog su un Portfolio con contenuti modificati → contenuti, menu e pagine identici + blog funzionante; upgrade da 0.2.0 |
| B. Email ✅ | `GF\Mail\Mailer`: SMTP proprio (SSL/STARTTLS, AUTH LOGIN/PLAIN/XOAUTH2), OAuth2 authorization code per M365 e Gmail (client id/secret dell'utente, refresh token cifrato con `Crypto`), fallback `mail()`; Impostazioni → Email con «Invia prova»; registro invii senza contenuti personali. | server SMTP finto nei test, mock OAuth |
| C. Builder visuale (punto 1) ✅ | Ogni pagina sceglie **Editor classico** o **Builder**. Modello JSON sezioni → colonne → widget; render PHP lato server con sole classi (nessuno stile inline); editor in `/admin` con trascinamento, pannello proprietà, anteprima, preset di layout. Widget: titolo, testo (Tiptap), immagine, pulsante/CTA, hero, slider, galleria, video (modulo embeds), accordion, schede, separatore/spaziatore, elenco articoli, griglia prodotti. | unit sul render/sanificazione, e2e salva/ricarica identico, verifica a schermo desktop/mobile |
| D. Catalogo ✅ | Tipo `product`: prezzo, prezzo scontato, SKU, stock (gestione sì/no, soglia bassa, esaurito/ordinabile), varianti per attributi (taglia, colore…) con prezzo/stock/SKU propri, prodotti digitali, categorie prodotto. Negozio pubblico `/negozio/`: viste griglia / elenco / compatta (predefinita dal pannello, scelta del visitatore), filtri categoria, prezzo, attributi, disponibilità, ordinamento. | e2e catalogo e filtri |
| E. Carrello e checkout ✅ | Carrello in sessione, coupon (percentuale/fisso/spedizione gratis, scadenza, limiti), spedizioni per zona (paesi) con tariffe fisse/gratis sopra soglia/ritiro, IVA per paese e classe (prezzi IVA inclusa o esclusa), checkout come ospite o con account. | e2e totali (IVA, coupon, spedizione) |
| F. Pagamenti ✅ | Stripe (riuso del modulo: Checkout Session + webhook), PayPal (Orders v2 + webhook verificato), bonifico (istruzioni/IBAN, ordine «in attesa» fino a conferma manuale). Stock scalato al pagamento, ripristinato su annullo/rimborso. | finte API Stripe/PayPal nei test |
| G. Ordini e notifiche ✅ | Stati come WooCommerce (in attesa di pagamento, in lavorazione, in sospeso, spedito, completato, annullato, rimborsato, fallito); tracking (corriere, numero, link); email a cliente e negozio per ogni passaggio, modelli modificabili; download digitali con link firmati a scadenza e limite di scaricamenti; pagina pubblica dell'ordine con link firmato. | e2e flusso completo con email catturate |
| H. Account cliente ✅ | Registrazione con conferma email, accesso, storico ordini, indirizzi, download; tabella separata dagli utenti del pannello. | e2e + controlli di sicurezza |
| I. Rilascio ✅ | Edizione Negozio nell'installer, starter del negozio, guida di benvenuto, docs, landing, build 0.3.0 firmata, regressione GF/CS. | tutte le suite |

Ogni fase si chiude con test verdi e annotazione in `memory.md`.

## Assunzioni da confermare
1. **Clienti senza 2FA obbligatoria** (resta obbligatoria per il pannello); 2FA facoltativa per i clienti più avanti.
2. **OAuth**: l'utente registra la propria app su Entra ID / Google Cloud e incolla client id e secret; il CMS mostra l'URL di redirect da usare.
3. Il builder vale per le **pagine**; articoli e prodotti restano sull'editor classico (il builder può incorporare griglie di articoli/prodotti).
4. Fatture: **non** generate dal CMS (solo riepilogo ordine); fatturazione elettronica italiana fuori ambito.
5. Valuta unica per negozio (EUR predefinito).
