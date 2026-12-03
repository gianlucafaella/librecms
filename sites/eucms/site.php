<?php
// LibreCMS: profilo generico distribuibile. La configurazione (portfolio, blog, podcast) si sceglie nell'installer;
// i moduli compatibili si attivano e disattivano dal pannello (Moduli). Nessun contenuto o marchio di altri siti.
return [
    'id' => 'eucms',
    'name' => 'Il mio sito',
    'domain' => 'example.org',
    'product' => 'LibreCMS',
    'package' => 'librecms',
    'php_min' => '8.2.0',
    'session' => 'eu_sid',
    'brand' => 'LibreCMS',
    // Pacchetto pubblico: il token dell'installer viene generato sul server alla prima visita (file in app/config).
    'install_token' => 'file',
    'modules' => [],
    // types: tipi di contenuto sempre presenti; modules: moduli compatibili; default: attivi dopo l'installazione.
    'editions' => [
        'portfolio' => [
            'label' => 'Portfolio',
            'text' => 'Lavori, progetti e articoli, con pagine di profilo, curriculum, download e contatti.',
            'types' => ['portfolio', 'project', 'post'],
            'modules' => ['menu', 'embeds', 'pdf', 'footnotes', 'collaborations'],
            'default' => ['menu', 'embeds'],
        ],
        'blog' => [
            'label' => 'Blog',
            'text' => 'Rivista o blog editoriale: articoli con categorie, autori, note e bibliografia; podcast facoltativo.',
            'types' => ['post'],
            'modules' => ['menu', 'homesections', 'authors', 'footnotes', 'embeds', 'podcast', 'pdf', 'copyprotect', 'stripe', 'collaborations', 'supporters'],
            'default' => ['menu', 'homesections', 'authors', 'footnotes', 'embeds'],
        ],
        'podcast' => [
            'label' => 'Podcast',
            'text' => 'Sito audio dedicato a podcast (serie ed episodi) e canzoni (artisti), con catalogo, ricerca, coda e player.',
            'types' => [],
            'modules' => ['podcast', 'music', 'menu', 'embeds'],
            'default' => ['podcast', 'music', 'menu'],
        ],
        'shop' => [
            'label' => 'Negozio',
            'text' => 'Negozio online: prodotti con varianti e magazzino, prodotti digitali, carrello, pagamenti, spedizioni e ordini con tracking.',
            'types' => [],
            'modules' => ['shop', 'menu', 'embeds'],
            'default' => ['shop', 'menu'],
        ],
    ],
];
