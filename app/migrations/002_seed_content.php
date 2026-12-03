<?php
// Contenuti iniziali delle pagine strutturate (versione generica, senza dati personali).
// Idempotente: inserisce solo ciò che non esiste. Articoli, portfolio e progetti arrivano dall'importer WXR.

$settings = [
    'site_name' => 'Il mio sito',
    'brand' => 'LibreCMS',
    'tagline' => 'Il tuo sito, libero',
    'email' => '',
    'email_note' => '',
    'email_note_url' => '',
    'telegram' => '',
    'location' => '',
    'socials' => json_encode([]),
    'footer_notice' => 'Tutti i contenuti di questo sito sono protetti. È vietato lo scraping, il text and data mining e l’uso dei contenuti per l’addestramento di sistemi di intelligenza artificiale (riserva ai sensi dell’art. 4 della Direttiva UE 2019/790).',
    'default_description' => 'Sito realizzato con LibreCMS: blog, portfolio, podcast o negozio.',
];

$pages = [
    ['home', 'Homepage', 'home', 0, [
        'eyebrow' => 'Benvenuto',
        'headline' => ['Il tuo sito,', 'il tuo', 'racconto'],
        'lead' => 'Presentati ai tuoi visitatori in poche righe: chi sei, cosa fai e perché dovrebbero leggerti.',
        'about_title' => 'In breve',
        'about' => '<p>Scrivi qui una breve presentazione di te o del tuo progetto.</p>',
        'blog_intro' => 'Idee, approfondimenti e aggiornamenti.',
        'cv_title' => 'Documenti',
        'cv_text' => 'Curriculum, presentazioni o materiali da scaricare.',
        'contact_title' => 'Hai un progetto in mente?',
        'contact_text' => 'Scrivimi: rispondo a ogni messaggio.',
    ]],
    ['profilo', 'Profilo', 'profile', 1, [
        'intro' => '<p>Racconta chi sei, il tuo percorso e le competenze che vuoi mettere in evidenza.</p>',
        'facts' => [],
        'education' => [],
        'courses' => [],
        'awards' => [],
        'skills' => [],
        'software' => [],
        'tech' => [],
    ]],
    ['cv', 'Curriculum', 'cv', 2, [
        'intro' => '<p>Qui puoi pubblicare il tuo curriculum e gli altri documenti da scaricare.</p>',
        'documents' => [],
    ]],
    ['portfolio', 'Portfolio', 'archive:portfolio', 3, [
        'intro' => '<p>Una selezione dei lavori più significativi.</p>',
    ]],
    ['progetti', 'Progetti', 'archive:project', 4, [
        'intro' => '<p>Progetti in cui sperimenti tecnologie e idee.</p>',
    ]],
    ['blog', 'Blog', 'archive:post', 5, [
        'intro' => '<p>Articoli e approfondimenti.</p>',
    ]],
    ['download', 'Download', 'downloads', 6, [
        'intro' => '<p>Risorse utili da scaricare.</p>',
        'groups' => [],
    ]],
    ['contatti', 'Contatti', 'contact', 7, [
        'intro' => '<p>Per collaborazioni, consulenze o semplicemente per parlare di un’idea: scegli il canale che preferisci.</p>',
    ]],
    ['privacy-policy', 'Privacy Policy', 'page', 90, []],
    ['cookie-policy-ue', 'Cookie Policy (UE)', 'page', 91, []],
    ['data-hosted-in-eu', 'Data Hosted in EU', 'page', 92, []],
];

$cookieBody = '<p>Questo sito utilizza esclusivamente <strong>cookie tecnici</strong> necessari al suo funzionamento. Non vengono utilizzati cookie di profilazione, di marketing o strumenti di tracciamento di terze parti.</p>'
    . '<h2>Cookie tecnici utilizzati</h2><ul><li><strong>gf_sid</strong>: cookie di sessione dell’area riservata, impostato solo agli amministratori che effettuano l’accesso. Scade alla chiusura del browser.</li></ul>'
    . '<p>La preferenza per il tema chiaro o scuro viene salvata solo nel browser del visitatore (localStorage) e non viene trasmessa al server.</p>'
    . '<p>Per i cookie tecnici non è richiesto il consenso (art. 122 del Codice Privacy e Linee guida del Garante del 10 giugno 2021). Per maggiori informazioni consulta la <a href="/privacy-policy/">Privacy Policy</a>.</p>';

return [
    function (PDO $pdo) use ($settings): void {
        $st = $pdo->prepare('INSERT IGNORE INTO gf_settings (name, value) VALUES (?, ?)');
        foreach ($settings as $k => $v) {
            $st->execute([$k, $v]);
        }
    },
    function (PDO $pdo) use ($pages, $cookieBody): void {
        $st = $pdo->prepare("INSERT IGNORE INTO gf_pages (slug, title, template, body, data, status, in_menu, sort, published_at, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, 'published', ?, ?, NOW(), NOW(), NOW())");
        foreach ($pages as [$slug, $title, $tpl, $sort, $data]) {
            $body = $slug === 'cookie-policy-ue' ? $cookieBody : null;
            $st->execute([$slug, $title, $tpl, $body, json_encode($data, JSON_UNESCAPED_UNICODE), $sort > 0 && $sort < 90 ? 1 : 0, $sort]);
        }
    },
];
