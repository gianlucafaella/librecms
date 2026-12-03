# Personalizzare LibreCMS con Claude Code

Claude Code può modificare il **contenuto** del sito tramite l'API (vedi la Guida nel pannello, «Collega Claude Code»). Questa guida riguarda invece l'**aspetto e i modelli** del sito: colori, impaginazione, sezioni della homepage.

Le modifiche si fanno sul tuo computer, mai direttamente dal web, e poi si caricano via FTP.

## 1. Scarica il sito

Con il tuo programma FTP (per esempio FileZilla) scarica in una cartella del computer, ad esempio `Documenti\mio-sito`:

- il file `CLAUDE.md`;
- la cartella `app/views/` (i modelli originali, da usare come riferimento);
- la cartella `app/custom/` e il file `assets/css/custom.css`, se esistono già.

Non scaricare `app/config/`: contiene le password del database e non serve.

## 2. Chiedi la modifica a Claude Code

Apri il terminale nella cartella e avvia Claude Code:

```powershell
cd "$HOME\Documents\mio-sito"
```

```powershell
claude
```

Claude Code legge `CLAUDE.md` e sa che deve lavorare solo nelle personalizzazioni. Esempi di richieste:

- «Rendi blu scuro lo sfondo dell'intestazione e ingrandisci il titolo della homepage.»
- «Nella homepage del podcast mostra prima i brani e poi le serie.»
- «Aggiungi sotto il menu una barra con il link alla newsletter.»

## 3. Carica le modifiche

Carica via FTP solo:

- `assets/css/custom.css`
- la cartella `app/custom/`

Poi, nel pannello, vai in **Dashboard → Svuota cache** e ricarica il sito.

## Perché solo queste cartelle

Gli aggiornamenti di LibreCMS sostituiscono i file del CMS ma non toccano mai `app/custom/` e `assets/css/custom.css`: le tue personalizzazioni restano. Per tornare all'aspetto originale, basta cancellare il file personalizzato.

Dopo un aggiornamento importante controlla il sito: se un modello originale è cambiato molto, una tua copia in `app/custom/views/` potrebbe aver bisogno di un ritocco. In quel caso chiedi a Claude Code di confrontarla con la nuova versione.
