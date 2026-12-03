<?php
declare(strict_types=1);

namespace GF\Install;

use GF\Core\Database as DB;

/**
 * Contenuti iniziali di una configurazione LibreCMS (pagine, menu, impostazioni), scelti nell'installer.
 * Idempotente: inserisce solo ciò che manca, non tocca testi già scritti.
 */
final class Starter
{
    public static function apply(string $edition, string $siteName): void
    {
        $settings = [
            'brand' => $siteName,
            'tagline' => ['portfolio' => 'Portfolio e progetti', 'blog' => 'Articoli e approfondimenti', 'podcast' => 'Podcast e musica da ascoltare'][$edition] ?? '',
            'default_description' => $siteName . ': ' . (['portfolio' => 'lavori, progetti e articoli.', 'blog' => 'articoli, approfondimenti e rubriche.', 'podcast' => 'podcast, episodi e canzoni da ascoltare.'][$edition] ?? ''),
            'socials' => '[]',
        ];
        foreach ($settings as $k => $v) {
            DB::run('INSERT IGNORE INTO gf_settings (name, value) VALUES (?, ?)', [$k, $v]);
        }
        self::area($edition);
    }

    /**
     * Pagine e voci di menu di un'area (all'installazione o attivata dopo dal pannello).
     * Crea solo le pagine con slug assente e aggiunge in coda al menu solo gli indirizzi che non ci sono già:
     * testi, pagine e menu esistenti non vengono toccati. Restituisce gli slug delle pagine create.
     * @return list<string>
     */
    public static function area(string $edition): array
    {
        $created = [];
        foreach (self::pages($edition) as [$slug, $title, $template, $data, $body, $status]) {
            $n = DB::run("INSERT IGNORE INTO gf_pages (slug, title, template, body, data, status, in_menu, sort, published_at, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, 0, 0, NOW(), NOW(), NOW())", [$slug, $title, $template, $body, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $status]);
            if ($n > 0) {
                $created[] = $slug;
            }
        }

        // Navigazione (modulo menu); le voci dei moduli spenti non vengono mostrate.
        $raw = DB::value("SELECT value FROM gf_settings WHERE name = 'menu'");
        $menu = $raw === null ? [] : json_data($raw);
        $urls = [];
        array_walk_recursive($menu, function ($v, $k) use (&$urls) {
            if ($k === 'url') {
                $urls[] = $v;
            }
        });
        foreach (self::menu($edition) as [$label, $url]) {
            if (!in_array($url, $urls, true)) {
                $menu[] = ['label' => $label, 'url' => $url, 'children' => []];
            }
        }
        \GF\Repositories\Settings::set('menu', json_encode($menu, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $created;
    }

    /** @return list<array{0: string, 1: string}> */
    public static function menu(string $edition): array
    {
        return match ($edition) {
            'portfolio' => [['Portfolio', '/portfolio/'], ['Progetti', '/progetti/'], ['Profilo', '/profilo/'], ['Blog', '/blog/'], ['Contatti', '/contatti/']],
            'blog' => [['Articoli', '/blog/'], ['Podcast', '/podcast/'], ['Chi siamo', '/chi-siamo/'], ['Contatti', '/contatti/']],
            'podcast' => [['Podcast', '/podcast/'], ['Brani', '/brani/'], ['Artisti', '/artisti/'], ['Cerca', '/cerca/']],
            'shop' => [['Negozio', '/negozio/'], ['Chi siamo', '/chi-siamo/'], ['Contatti', '/contatti/'], ['Account', '/account/'], ['Carrello', '/carrello/']],
            default => [],
        };
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: array, 4: ?string, 5: string}> slug, titolo, template, dati, corpo, stato */
    private static function pages(string $edition): array
    {
        $legal = [
            ['privacy-policy', 'Privacy Policy', 'page', [], '<p><strong>Da completare prima della pubblicazione</strong>: indica il titolare del trattamento, i dati raccolti (ad esempio i messaggi inviati dai moduli), le finalità, la base giuridica, i tempi di conservazione e i diritti degli interessati.</p>', 'draft'],
            ['cookie-policy', 'Cookie Policy', 'page', [], '<p>Questo sito usa solo <strong>cookie tecnici</strong>: il cookie di sessione dell’area riservata, impostato soltanto a chi accede al pannello. Non usa cookie di profilazione né strumenti di tracciamento di terze parti.</p>'
                . '<p>Il tema chiaro o scuro e, nei siti audio, la coda di ascolto sono salvati solo nel browser del visitatore (localStorage) e non vengono inviati al server.</p>'
                . '<p>I contenuti esterni (video, audio di altri servizi) vengono caricati solo dopo un clic del visitatore.</p>', 'published'],
        ];
        $contact = ['contatti', 'Contatti', 'contact', ['intro' => '<p>Scrivici per informazioni, proposte o collaborazioni.</p>'], null, 'published'];

        return match ($edition) {
            'portfolio' => [
                ['home', 'Homepage', 'home', [
                    'eyebrow' => 'Portfolio',
                    'headline' => ['Progetti,', 'idee', 'e lavori'],
                    'lead' => 'Una presentazione breve di chi sei e di cosa fai. Puoi modificare questo testo dal pannello, in Pagine → Homepage.',
                    'about_title' => 'In breve',
                    'about' => '<p>Racconta in poche righe il tuo percorso e il tuo modo di lavorare.</p>',
                    'blog_intro' => 'Articoli e approfondimenti.',
                    'cv_title' => 'Curriculum', 'cv_text' => 'Il curriculum in formato PDF.',
                    'contact_title' => 'Hai un progetto in mente?', 'contact_text' => 'Scrivimi: rispondo a ogni messaggio.',
                ], null, 'published'],
                ['profilo', 'Profilo', 'profile', ['intro' => '<p>Chi sei, cosa sai fare e con quali strumenti lavori.</p>', 'facts' => []], null, 'published'],
                ['cv', 'Curriculum', 'cv', ['intro' => '<p>Documenti da scaricare: carica i PDF nella libreria Media e aggiungili qui.</p>', 'documents' => []], null, 'published'],
                ['portfolio', 'Portfolio', 'archive:portfolio', ['intro' => '<p>Una selezione dei lavori.</p>'], null, 'published'],
                ['progetti', 'Progetti', 'archive:project', ['intro' => '<p>Progetti personali e sperimentazioni.</p>'], null, 'published'],
                ['blog', 'Blog', 'archive:post', ['intro' => '<p>Articoli e approfondimenti.</p>'], null, 'published'],
                $contact,
                ...$legal,
            ],
            'blog' => [
                ['home', 'Homepage', 'home', ['intro' => '<p>Articoli, approfondimenti e rubriche. Modifica questo testo dal pannello, in Pagine → Homepage.</p>'], null, 'published'],
                ['blog', 'Articoli', 'archive:post', ['intro' => '<p>Tutti gli articoli, dal più recente.</p>'], null, 'published'],
                ['podcast', 'Podcast', 'archive:podcast', ['intro' => '<p>Gli episodi da ascoltare.</p>'], null, 'published'],
                ['chi-siamo', 'Chi siamo', 'page', [], '<p>Racconta il progetto, la redazione e lo spirito della rivista.</p>', 'published'],
                $contact,
                ...$legal,
            ],
            'podcast' => [
                ['home', 'Homepage', 'home', ['intro' => '<p>Podcast e musica da ascoltare, senza interruzioni mentre navighi.</p>'], null, 'published'],
                ['podcast', 'Podcast', 'archive:podcast', ['intro' => '<p>Tutte le serie e gli episodi.</p>'], null, 'published'],
                ['brani', 'Brani', 'archive:song', ['intro' => '<p>Tutte le canzoni, dalla più recente.</p>'], null, 'published'],
                ['chi-siamo', 'Chi siamo', 'page', [], '<p>Racconta chi cura il catalogo e come proporre un podcast o un brano.</p>', 'published'],
                $contact,
                ...$legal,
            ],
            'shop' => [
                ['home', 'Homepage', 'home', ['intro' => '<p>Benvenuti nel negozio. Modifica questo testo dal pannello, in Pagine → Homepage.</p>'], null, 'published'],
                ['chi-siamo', 'Chi siamo', 'page', [], '<p>Racconta chi siete, cosa vendete e perché.</p>', 'published'],
                // In bozza: la cassa mostra il link alle condizioni solo quando la pagina è pubblicata.
                ['condizioni-di-vendita', 'Condizioni di vendita', 'page', [], '<p><strong>Da completare prima di vendere</strong>: dati del venditore (ragione sociale, sede, partita IVA, contatti), '
                    . 'prezzi e IVA, modalità di pagamento, tempi e costi di spedizione, diritto di recesso (14 giorni per i consumatori, con le eccezioni per i contenuti digitali), '
                    . 'garanzia legale di conformità, resi e rimborsi, risoluzione delle controversie.</p>', 'draft'],
                $contact,
                ...$legal,
            ],
            default => [],
        };
    }
}
