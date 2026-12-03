<?php
declare(strict_types=1);

/**
 * Test end-to-end dei moduli opzionali (authors, footnotes, embeds, podcast, pdf, copyprotect) contro il server
 * di sviluppo di un sito che li attiva. Crea utenti e contenuti di prova e li elimina alla fine.
 * Uso: GF_SITE=culturasommersa php tests/e2e-modules.php http://localhost:8081
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$siteId = getenv('GF_SITE') ?: exit("Imposta GF_SITE (es. culturasommersa)\n");
define('PUBLIC_PATH', dirname(__DIR__) . "/sites/$siteId/.dev/public");
require dirname(__DIR__) . '/app/bootstrap.php';

use GF\Core\Cache;
use GF\Core\Config;
use GF\Core\Crypto;
use GF\Core\Database as DB;
use GF\Core\Totp;
use GF\Modules\Authors;
use GF\Modules\Footnotes;

Config::loadFile(CONFIG_PATH . '/config.php') || exit("CMS non installato\n");
DB::set(DB::connect(Config::get('db')));
$base = rtrim($argv[1] ?? 'http://localhost:8081', '/');
$fails = 0;
$cleanup = ['users' => [], 'entries' => [], 'authors' => [], 'media' => []];

function req(string $jar, string $method, string $path, array $post = []): array
{
    global $base;
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => 120]);
    if ($method === 'POST') {
        $multipart = (bool) array_filter($post, fn ($v) => $v instanceof CURLFile);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $multipart ? $post : http_build_query($post));
    }
    $raw = (string) curl_exec($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);
    $h = substr($raw, 0, $info['header_size']);
    preg_match('/^Location:\s*(.+)$/mi', $h, $loc);
    return [$info['http_code'], substr($raw, $info['header_size']), trim($loc[1] ?? ''), $h];
}

function csrf(string $html): string
{
    preg_match('/name="_csrf" value="([a-f0-9]+)"/', $html, $m);
    return $m[1] ?? '';
}

function check(string $label, bool $ok, string $extra = ''): void
{
    global $fails;
    echo ($ok ? '  ok   ' : '  FAIL ') . $label . ($ok || $extra === '' ? '' : " — $extra") . "\n";
    $fails += $ok ? 0 : 1;
}

/** Crea un utente con 2FA attiva ed effettua l’accesso; restituisce [jar, csrf, id, password, segreto TOTP]. */
function loginAs(string $role): array
{
    global $cleanup;
    $email = "mod-$role-" . bin2hex(random_bytes(3)) . '@example.test';
    $pass = 'Mod-Password-Prova-' . bin2hex(random_bytes(3));
    $secret = Totp::generateSecret();
    $now = date('Y-m-d H:i:s');
    $id = DB::insert('gf_users', ['email' => $email, 'display_name' => "Prova $role", 'password_hash' => Crypto::hashPassword($pass), 'role' => $role,
        'totp_secret_enc' => Crypto::encrypt($secret), 'totp_enabled' => 1, 'created_at' => $now, 'updated_at' => $now]);
    $cleanup['users'][] = $id;
    $jar = (string) tempnam(sys_get_temp_dir(), 'gfmod');
    [, $html] = req($jar, 'GET', '/admin/login');
    req($jar, 'POST', '/admin/login', ['_csrf' => csrf($html), 'email' => $email, 'password' => $pass]);
    [, $html] = req($jar, 'GET', '/admin/login/2fa');
    req($jar, 'POST', '/admin/login/2fa', ['_csrf' => csrf($html), 'code' => Totp::code($secret, intdiv(time(), 30))]);
    [, $html] = req($jar, 'GET', '/admin/security');
    return [$jar, csrf($html), $id, $pass, $secret];
}

/** Salva un articolo dal pannello e restituisce [codice HTTP, id]. */
function saveEntry(string $jar, string $token, array $fields, ?int $id = null, string $type = 'post'): array
{
    global $cleanup;
    $path = $id ? "/admin/contenuti/$type/$id" : "/admin/contenuti/$type/nuovo";
    [$c, , $loc] = req($jar, 'POST', $path, ['_csrf' => $token, 'published_at' => date('Y-m-d\TH:i', time() - 60)] + $fields);
    $newId = preg_match('#/(\d+)$#', $loc, $m) ? (int) $m[1] : $id;
    if ($newId && !in_array($newId, $cleanup['entries'], true)) {
        $cleanup['entries'][] = $newId;
    }
    return [$c, $newId];
}

try {
    if (module('authors')) {
        echo "Modulo authors: ruoli e autori multipli\n";
        [$aj, $at, $authorUid] = loginAs('author');
        [$ej, $et] = loginAs('editor');
        $guest = Authors::uniqueSlug('Ospite Prova');
        $guestId = DB::insert('gf_authors', ['slug' => $guest, 'name' => 'Ospite Prova', 'bio' => '<p>Profilo senza account.</p>', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
        $cleanup['authors'][] = $guestId;

        [$c] = req($aj, 'GET', '/admin');
        check('autore: /admin → elenco dei propri contenuti', $c === 303);
        foreach (['/admin/pagine', '/admin/impostazioni', '/admin/utenti', '/admin/sistema', '/admin/autori', '/admin/registro', '/admin/redirect'] as $u) {
            [$c] = req($aj, 'GET', $u);
            check("autore: GET $u → 403", $c === 403, (string) $c);
        }
        [$c, $own] = saveEntry($aj, $at, ['title' => 'Articolo autore ' . bin2hex(random_bytes(2)), 'body' => '<p>Testo</p>', 'status' => 'published', 'authors' => [(string) $guestId]]);
        $row = DB::one('SELECT status FROM gf_entries WHERE id = ?', [$own]);
        check('autore: "Pubblicato" diventa "In revisione"', $c === 303 && ($row['status'] ?? '') === 'review', $row['status'] ?? (string) $c);
        $names = array_column(Authors::forEntry((int) $own), 'name');
        check('autore incluso automaticamente come primo autore, coautore mantenuto', count($names) === 2 && $names[0] === 'Prova author' && $names[1] === 'Ospite Prova', implode(', ', $names));

        [$c, $other] = saveEntry($ej, $et, ['title' => 'Articolo editor ' . bin2hex(random_bytes(2)), 'body' => '<p>Altro</p>', 'status' => 'draft']);
        [$c] = req($aj, 'GET', "/admin/contenuti/post/$other");
        check('autore: contenuto altrui → 403', $c === 403, (string) $c);
        [$c] = req($aj, 'POST', "/admin/contenuti/post/$other/elimina", ['_csrf' => $at]);
        check('autore: eliminare contenuto altrui → 403, contenuto intatto', $c === 403 && DB::value('SELECT id FROM gf_entries WHERE id = ?', [$other]), (string) $c);
        [, $list] = req($aj, 'GET', '/admin/contenuti/post');
        check('autore: l’elenco mostra solo i propri contenuti', str_contains($list, "/admin/contenuti/post/$own\"") && !str_contains($list, "/admin/contenuti/post/$other\""));

        [$c] = saveEntry($ej, $et, ['title' => DB::value('SELECT title FROM gf_entries WHERE id = ?', [$own]), 'slug' => DB::value('SELECT slug FROM gf_entries WHERE id = ?', [$own]),
            'body' => '<p>Testo</p>', 'status' => 'published', 'authors' => array_map('strval', array_column(Authors::forEntry((int) $own), 'id'))], $own);
        check('editor: pubblica il contenuto in revisione', DB::value('SELECT status FROM gf_entries WHERE id = ?', [$own]) === 'published');
        [$c] = req($aj, 'GET', "/admin/contenuti/post/$own");
        check('autore: non modifica più un contenuto pubblicato', $c === 403, (string) $c);

        Cache::flush();
        $slug = DB::value('SELECT slug FROM gf_entries WHERE id = ?', [$own]);
        [$c, $html] = req((string) tempnam(sys_get_temp_dir(), 'gfmod'), 'GET', "/blog/$slug/");
        check('articolo: firma con entrambi gli autori e link alle pagine autore', $c === 200 && str_contains($html, 'rel="author">Prova author</a> e <a href="/autori/' . $guest . '/"'));
        check('articolo: JSON-LD author con due Person', (bool) preg_match('/"author":\[\{"@type":"Person","name":"Prova author"/', $html));
        [$c, $html] = req((string) tempnam(sys_get_temp_dir(), 'gfmod'), 'GET', "/autori/$guest/");
        check('pagina autore senza account: bio e articolo', $c === 200 && str_contains($html, 'Profilo senza account.') && str_contains($html, "/blog/$slug/"));

        $tok = \GF\Services\ApiTokens::create($authorUid, 'mod', ['content:read'], 30);
        $ch = curl_init("$base/api/v1/entries");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tok]]);
        curl_exec($ch);
        check('autore: API rifiutata (403)', curl_getinfo($ch, CURLINFO_HTTP_CODE) === 403);
        curl_close($ch);
    }

    if (module('footnotes')) {
        echo "Modulo footnotes: note e bibliografia Chicago\n";
        $book = ['kind' => 'book', 'authors' => 'Eco, Umberto', 'year' => '1962', 'title' => 'Opera aperta', 'publisher' => 'Bompiani', 'place' => 'Milano'];
        check('Chicago: libro', Footnotes::chicago($book) === 'Eco, Umberto. 1962. <em>Opera aperta</em>. Milano: Bompiani.', Footnotes::chicago($book));
        $art = ['kind' => 'article', 'authors' => 'Rossi, Anna; Bianchi, Luca', 'year' => '2020', 'title' => 'Archivi <sommersi>', 'container' => 'Rivista', 'volume' => '12', 'issue' => '3', 'pages' => '45–67', 'url' => 'https://example.org/a'];
        check('Chicago: articolo, due autori, escaping', Footnotes::chicago($art) === 'Rossi, Anna e Luca Bianchi. 2020. «Archivi &lt;sommersi&gt;». <em>Rivista</em> 12 (3): 45–67. <a href="https://example.org/a" rel="noopener">https://example.org/a</a>.', Footnotes::chicago($art));
        check('citazione breve', Footnotes::shortCitation($art) === 'Rossi e Bianchi 2020');

        [$ej2, $et2] = loginAs('editor');
        $body = '<p>Uno<sup data-note="a1">9</sup> due<sup data-note="b2"></sup> ancora<sup data-note="a1"></sup> fantasma<sup data-note="zz"></sup> cattivo<sup data-note="x y"></sup></p>';
        [$c, $fid] = saveEntry($ej2, $et2, ['title' => 'Note ' . bin2hex(random_bytes(2)), 'body' => $body, 'status' => 'published',
            'notes' => ['a1' => ['text' => '<em>Prima</em> nota<script>alert(1)</script>'], 'b2' => ['text' => '', 'ref' => 'r-eco'], 'orfana' => ['text' => 'senza segnaposto']],
            'refs' => [['id' => 'r-altro', 'sort' => '0'] + $art, ['id' => 'r-eco', 'sort' => '1'] + $book, ['title' => '', 'authors' => '']]]);
        $row = DB::one('SELECT body, data FROM gf_entries WHERE id = ?', [$fid]);
        $d = json_decode((string) ($row['data'] ?? '{}'), true);
        check('salvataggio: segnaposto puliti (vuoti, id non valido rimosso)', str_contains((string) $row['body'], '<sup data-note="a1"></sup>') && !str_contains((string) $row['body'], 'data-note="x y"'), (string) $row['body']);
        check('salvataggio: note sanificate, nota orfana e riga vuota scartate', array_column($d['notes'] ?? [], 'id') === ['a1', 'b2'] && ($d['notes'][0]['text'] ?? '') === '<em>Prima</em> nota' && count($d['refs'] ?? []) === 2, json_encode($d));

        Cache::flush();
        $slug = DB::value('SELECT slug FROM gf_entries WHERE id = ?', [$fid]);
        [$c, $html] = req((string) tempnam(sys_get_temp_dir(), 'gfmod'), 'GET', "/blog/$slug/");
        check('pubblico: richiami numerati nell’ordine, ripetizione con ancora distinta', $c === 200 && str_contains($html, 'id="fnref-1"') && str_contains($html, 'id="fnref-2"') && str_contains($html, 'id="fnref-1-2"') && !str_contains($html, 'fnref-3'));
        check('pubblico: segnaposto senza nota rimosso', !str_contains($html, 'data-note'));
        check('pubblico: nota con link di ritorno, nota solo-fonte → citazione breve', str_contains($html, '<li id="fn-1" role="doc-endnote"><em>Prima</em> nota <a href="#fnref-1"') && str_contains($html, '<li id="fn-2" role="doc-endnote">Eco 1962 '));
        $p1 = strpos($html, 'Eco, Umberto. 1962.');
        $p2 = strpos($html, 'Rossi, Anna e Luca Bianchi');
        check('pubblico: bibliografia in ordine di citazione (citata prima, poi le altre)', $p1 !== false && $p2 !== false && $p1 < $p2);

        $tok = \GF\Services\ApiTokens::create((int) DB::value('SELECT id FROM gf_users WHERE id = ?', [end($cleanup['users'])]), 'fn', ['content:write'], 30);
        $ch = curl_init("$base/api/v1/entries/$fid");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => 'PATCH', CURLOPT_POSTFIELDS => json_encode(['title' => 'Note rinominate']),
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tok, 'Content-Type: application/json']]);
        curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $d = json_decode((string) DB::value('SELECT data FROM gf_entries WHERE id = ?', [$fid]), true);
        check('API: aggiornamento parziale conserva note e bibliografia', $code === 200 && count($d['notes'] ?? []) === 2 && count($d['refs'] ?? []) === 2, "$code " . json_encode($d));
    }

    if (module('embeds') || module('podcast')) {
        echo "Caricamento audio/video\n";
        [$mj, $mt] = loginAs('editor');
        $tmpDir = sys_get_temp_dir();
        $upload = function (string $name, string $bytes) use ($mj, $mt, $tmpDir, &$cleanup): ?array {
            $p = "$tmpDir/" . bin2hex(random_bytes(4)) . '-' . $name;
            file_put_contents($p, $bytes);
            $before = (int) DB::value('SELECT COALESCE(MAX(id), 0) FROM gf_media');
            req($mj, 'POST', '/admin/media', ['_csrf' => $mt, 'files[0]' => new CURLFile($p, '', $name)]);
            unlink($p);
            $row = DB::one('SELECT id, path, mime FROM gf_media WHERE id > ? ORDER BY id DESC LIMIT 1', [$before]);
            if ($row) {
                $cleanup['media'][] = $row;
            }
            return $row;
        };
        $mp3 = 'ID3' . "\x04\x00\x00\x00\x00\x00\x00" . str_repeat("\xFF\xFB\x90\x64" . str_repeat("\x00", 413), 20);
        $audio = $upload('episodio.mp3', $mp3);
        check('MP3 accettato e salvato con estensione decisa dal server', $audio !== null && $audio['mime'] === 'audio/mpeg' && str_ends_with($audio['path'], '.mp3'), json_encode($audio));
        $mp4 = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom" . str_repeat("\x00", 512);
        $video = $upload('clip.mp4', $mp4);
        check('MP4 accettato', $video !== null && $video['mime'] === 'video/mp4' && str_ends_with($video['path'], '.mp4'), json_encode($video));
        check('script travestito da .mp3 rifiutato', $upload('finto.mp3', "<?php echo 'x'; ?>\n") === null);
    }

    if (module('embeds')) {
        echo "Modulo embeds: video e audio incorporati\n";
        $cases = ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10' => 'youtube:dQw4w9WgXcQ', 'https://youtu.be/dQw4w9WgXcQ' => 'youtube:dQw4w9WgXcQ',
            'https://www.youtube.com/shorts/dQw4w9WgXcQ' => 'youtube:dQw4w9WgXcQ', 'https://vimeo.com/235215203' => 'vimeo:235215203',
            'https://open.spotify.com/episode/4rOoJ6Egrf8K2IrywzwOMk?si=x' => 'spotify:episode/4rOoJ6Egrf8K2IrywzwOMk',
            'https://soundcloud.com/artista/brano' => 'soundcloud:artista/brano', 'https://www.example.org/media/uploads/a.mp4' => 'file:/media/uploads/a.mp4',
            'javascript:alert(1)' => null, 'https://evil.example/watch?v=dQw4w9WgXcQ' => null, '/media/uploads/../config.mp4' => null, '/media/uploads/x.php' => null];
        $bad = array_filter($cases, fn ($want, $url) => \GF\Modules\Embeds::normalize($url) !== $want, ARRAY_FILTER_USE_BOTH);
        check('URL riconosciuti e normalizzati, altri rifiutati', !$bad, implode(', ', array_keys($bad)));

        $vpath = '/media/' . ($video['path'] ?? 'uploads/x.mp4');
        $body = '<p>Intro</p><figure data-embed="https://www.youtube.com/watch?v=dQw4w9WgXcQ">vecchio</figure><figure data-embed="javascript:alert(1)"></figure>'
            . '<iframe src="https://evil.example/"></iframe><figure data-embed="' . $vpath . '"></figure><figure data-embed="https://open.spotify.com/episode/4rOoJ6Egrf8K2IrywzwOMk"></figure>';
        [$c, $eid] = saveEntry($mj, $mt, ['title' => 'Video ' . bin2hex(random_bytes(2)), 'body' => $body, 'status' => 'published']);
        $saved = (string) DB::value('SELECT body FROM gf_entries WHERE id = ?', [$eid]);
        check('salvataggio: embed normalizzati, javascript: e iframe rimossi', str_contains($saved, '<figure data-embed="youtube:dQw4w9WgXcQ"></figure>')
            && !str_contains($saved, 'javascript') && !str_contains($saved, 'iframe') && !str_contains($saved, 'vecchio'), $saved);

        Cache::flush();
        $slug = DB::value('SELECT slug FROM gf_entries WHERE id = ?', [$eid]);
        [$c, $html, , $headers] = req((string) tempnam(sys_get_temp_dir(), 'gfmod'), 'GET', "/blog/$slug/");
        check('pubblico: nessun iframe prima del consenso, blocco con pulsante e link esterno', $c === 200 && !str_contains($html, '<iframe')
            && str_contains($html, 'data-embed-src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"') && str_contains($html, 'class="embed-load"')
            && str_contains($html, 'href="https://www.youtube.com/watch?v=dQw4w9WgXcQ"'));
        check('pubblico: Spotify come audio, file caricato come <video> nativo', str_contains($html, 'embed-spotify is-audio') && str_contains($html, '<video controls preload="metadata" src="' . $vpath . '">'));
        check('CSP: frame-src limitato ai provider ammessi', (bool) preg_match('/Content-Security-Policy:.*frame-src https:\/\/www\.youtube-nocookie\.com https:\/\/player\.vimeo\.com/i', $headers));
    }

    if (module('podcast')) {
        echo "Modulo podcast: episodi e feed\n";
        $apath = '/media/' . ($audio['path'] ?? 'uploads/x.mp3');
        [$c, , ] = req($mj, 'POST', '/admin/contenuti/podcast/nuovo', ['_csrf' => $mt, 'title' => 'Episodio errato', 'body' => '<p>x</p>', 'status' => 'draft',
            'data_audio' => 'http://insicuro.example/a.mp3', 'data_duration' => '99 minuti']);
        check('episodio: audio non https e durata non valida → errori, nessun salvataggio', $c === 200 && !DB::value("SELECT id FROM gf_entries WHERE title = 'Episodio errato'"), (string) $c);
        [$c, $pid] = saveEntry($mj, $mt, ['title' => 'Episodio ' . bin2hex(random_bytes(2)), 'excerpt' => 'Puntata di prova', 'body' => '<p>Note dell’episodio</p>', 'status' => 'published',
            'data_audio' => $apath, 'data_duration' => '12:34', 'data_episode' => '3', 'data_season' => '1'], null, 'podcast');
        $d = json_decode((string) DB::value('SELECT data FROM gf_entries WHERE id = ?', [$pid]), true);
        check('episodio salvato con audio, durata, numero e stagione', ($d['audio'] ?? '') === $apath && ($d['duration'] ?? '') === '12:34' && ($d['episode'] ?? 0) === 3 && ($d['season'] ?? 0) === 1, json_encode($d));

        Cache::flush();
        $slug = DB::value('SELECT slug FROM gf_entries WHERE id = ?', [$pid]);
        [$c, $html, , $headers] = req((string) tempnam(sys_get_temp_dir(), 'gfmod'), 'GET', "/podcast/$slug/");
        check('pagina episodio: lettore audio e dati', $c === 200 && str_contains($html, '<audio controls preload="metadata" src="' . $apath . '">') && str_contains($html, 'Episodio 3 · Stagione 1 · 12:34'), substr($html, (int) strpos($html, 'episode-player') - 20, 400));
        check('CSP: media-src per audio esterni https', str_contains($headers, "media-src 'self' https:"));
        [$c, $xml, , $headers] = req((string) tempnam(sys_get_temp_dir(), 'gfmod'), 'GET', '/podcast/feed.xml');
        $feed = @simplexml_load_string($xml);
        $item = null;
        foreach ($feed ? $feed->channel->item : [] as $it) {
            if ((string) $it->title === DB::value('SELECT title FROM gf_entries WHERE id = ?', [$pid])) {
                $item = $it;
            }
        }
        $it = $item ? $item->children('http://www.itunes.com/dtds/podcast-1.0.dtd') : null;
        check('feed podcast: XML valido con enclosure (tipo e dimensione) e campi iTunes', $c === 200 && str_contains($headers, 'application/rss+xml') && $item !== null
            && (string) $item->enclosure['type'] === 'audio/mpeg' && (int) $item->enclosure['length'] === strlen($mp3)
            && str_ends_with((string) $item->enclosure['url'], $apath) && (string) $it->episode === '3' && (string) $it->duration === '12:34', substr($xml, 0, 300));
    }

    if (module('pdf') || module('copyprotect')) {
        echo "Moduli pdf e copyprotect\n";
        [$pj, $pt] = loginAs('editor');
        $body = '<h2>Primo</h2><p>Testo<sup data-note="p1"></sup> del PDF.</p><figure data-embed="https://youtu.be/dQw4w9WgXcQ"></figure><h2>Secondo</h2><p>Fine.</p>';
        [$c, $qid] = saveEntry($pj, $pt, ['title' => 'PDF ' . bin2hex(random_bytes(2)), 'body' => $body, 'status' => 'published', 'notes' => ['p1' => ['text' => 'Una nota']]]);
        $slug = DB::value('SELECT slug FROM gf_entries WHERE id = ?', [$qid]);
        Cache::flush();
        [$c, $html] = req((string) tempnam(sys_get_temp_dir(), 'gfmod'), 'GET', "/blog/$slug/");
        if (module('pdf')) {
            check('articolo: pulsante «Scarica il PDF»', str_contains($html, 'href="/blog/' . $slug . '/pdf/"'));
        }
        if (module('copyprotect')) {
            check('articolo: testo protetto e avviso di licenza', str_contains($html, 'class="prose article-body" data-protect') && (!isset(SITE['license']) || str_contains($html, 'licenza')));
        }
        if (module('pdf')) {
            $jar = (string) tempnam(sys_get_temp_dir(), 'gfmod');
            $t0 = microtime(true);
            [$c, $pdf, , $h] = req($jar, 'GET', "/blog/$slug/pdf/");
            check('PDF: 200, application/pdf, allegato, noindex', $c === 200 && str_starts_with($pdf, '%PDF-') && str_contains($h, 'application/pdf')
                && str_contains($h, 'filename="' . $slug . '.pdf"') && str_contains($h, 'X-Robots-Tag: noindex'), "$c " . substr($h, 0, 200));
            check('PDF: documento con pagine e contenuto non banale', strlen($pdf) > 10000 && substr_count($pdf, '/Type /Page') >= 1, (string) strlen($pdf));
            $cached = glob(STORAGE_PATH . "/cache/pdf/$qid-*.pdf") ?: [];
            [, $pdf2] = req($jar, 'GET', "/blog/$slug/pdf/");
            check('PDF: messo in cache e riservito identico', count($cached) === 1 && $pdf2 === $pdf);
            DB::run('UPDATE gf_entries SET body = ?, updated_at = NOW() + INTERVAL 1 SECOND WHERE id = ?', [$body . '<p>Aggiunta.</p>', $qid]);
            req($jar, 'GET', "/blog/$slug/pdf/");
            $after = glob(STORAGE_PATH . "/cache/pdf/$qid-*.pdf") ?: [];
            check('PDF: contenuto modificato → rigenerato, vecchia versione rimossa', count($after) === 1 && $after !== $cached);
            DB::run("UPDATE gf_entries SET status = 'draft' WHERE id = ?", [$qid]);
            [$c] = req($jar, 'GET', "/blog/$slug/pdf/");
            check('PDF: bozza → 404', $c === 404, (string) $c);
            array_map('unlink', glob(STORAGE_PATH . "/cache/pdf/$qid-*.pdf") ?: []);
        }
    }

    if (module('stripe')) {
        echo "Modulo stripe: configurazione, Checkout, webhook, rimborsi (API finta: GF_STRIPE_API sul server di test)\n";
        $mockLog = sys_get_temp_dir() . '/gf-stripe-mock.log';
        @unlink($mockLog);
        $mockCalls = fn () => array_map(fn ($l) => json_decode($l, true), array_filter(explode("\n", (string) @file_get_contents($mockLog))));
        $savedSettings = DB::all("SELECT name, value FROM gf_settings WHERE name LIKE 'stripe\\_%'");
        $cleanup['stripe'] = true;
        $origin = rtrim((string) Config::get('app.url'), '/');
        $raw = function (string $path, string $body, array $headers) use (&$base): array {
            $ch = curl_init($base . $path);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers, CURLOPT_HEADER => true]);
            $r = (string) curl_exec($ch);
            $i = curl_getinfo($ch);
            curl_close($ch);
            preg_match('/^Location:\s*(.+)$/mi', substr($r, 0, $i['header_size']), $loc);
            return [$i['http_code'], substr($r, $i['header_size']), trim($loc[1] ?? '')];
        };

        [$sj, $st] = loginAs('admin');
        [$ej3] = loginAs('editor');
        [$c] = req($ej3, 'GET', '/admin/donazioni');
        check('editor: /admin/donazioni → 403', $c === 403, (string) $c);
        $sk = 'sk_test_' . bin2hex(random_bytes(12));
        $whsec = 'whsec_' . bin2hex(random_bytes(16));
        // Il login con password + 2FA vale come conferma d'identità per 5 minuti (Auth::REAUTH_WINDOW): niente /admin/reauth qui.
        req($sj, 'POST', '/admin/donazioni', ['_csrf' => $st, 'action' => 'settings', 'mode' => 'live', 'sk_test' => $sk, 'whsec_test' => $whsec, 'sk_live' => 'sk_test_sbagliata12345678', 'amounts' => '5,10,abc,25,0']);
        $stored = DB::value("SELECT value FROM gf_settings WHERE name = 'stripe_sk_test'");
        check('chiavi salvate cifrate, chiave live di modalità sbagliata rifiutata, live non attivabile senza chiavi', str_starts_with((string) $stored, 'v1:') && !str_contains((string) $stored, $sk)
            && \GF\Modules\Stripe::secret('sk', 'test') === $sk && \GF\Modules\Stripe::secret('sk', 'live') === '' && \GF\Modules\Stripe::mode() === 'test'
            && DB::value("SELECT value FROM gf_settings WHERE name = 'stripe_amounts'") === '5,10,25');
        [, $html] = req($sj, 'GET', '/admin/donazioni');
        check('pannello: chiave mai mostrata per intero', !str_contains($html, $sk) && !str_contains($html, $whsec) && str_contains($html, 'sk_test_…' . substr($sk, -4)));
        req($sj, 'POST', '/admin/donazioni', ['_csrf' => $st, 'action' => 'check']);
        $calls = $mockCalls();
        check('verifica connessione: GET /v1/balance con la chiave test', ($calls[0]['p'] ?? '') === '/v1/balance' && ($calls[0]['key'] ?? '') === $sk);

        // Form pubblico (pagina /sostienici/ temporanea se non esiste).
        if (!DB::value("SELECT id FROM gf_pages WHERE slug = 'sostienici'")) {
            $cleanup['page'] = DB::insert('gf_pages', ['slug' => 'sostienici', 'title' => 'Sostienici', 'body' => '<p>Aiutaci.</p>', 'status' => 'published',
                'published_at' => date('Y-m-d H:i:s', time() - 60), 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
        }
        Cache::flush();
        [$c, $html] = req((string) tempnam(sys_get_temp_dir(), 'gfmod'), 'GET', '/sostienici/');
        check('pagina /sostienici/: form di donazione con importi configurati', $c === 200 && str_contains($html, 'action="/stripe/dona"') && str_contains($html, 'value="25"') && !str_contains($html, 'name="_csrf"'));

        $donate = fn (array $f, array $h = []) => $raw('/stripe/dona', http_build_query($f), $h);
        [$c] = $donate(['amount' => '10']);
        check('donazione senza Origin/Referer del sito → 400', $c === 400, (string) $c);
        [$c] = $donate(['amount' => '10'], ['Origin: https://evil.example']);
        check('donazione da altra origine → 400', $c === 400, (string) $c);
        $before = (int) DB::value('SELECT COUNT(*) FROM gf_donations');
        [$c, , $loc] = $donate(['amount' => '10', 'website' => 'bot'], ["Origin: $origin"]);
        [$c2, , $loc2] = $donate(['amount' => 'altro', 'custom' => '0,50'], ["Origin: $origin"]);
        check('honeypot e importo sotto il minimo → nessuna sessione', str_contains($loc, 'esito=errore') && str_contains($loc2, 'esito=importo') && (int) DB::value('SELECT COUNT(*) FROM gf_donations') === $before);
        @unlink($mockLog);
        [$c, , $loc] = $donate(['amount' => 'altro', 'custom' => '25,50', 'frequency' => 'monthly', 'public' => '1'], ["Origin: $origin"]);
        $calls = $mockCalls();
        $p = $calls[0]['params'] ?? [];
        $don = DB::one('SELECT * FROM gf_donations ORDER BY id DESC LIMIT 1');
        $cleanup['donations'][] = (int) ($don['id'] ?? 0);
        check('Checkout: 303 verso checkout.stripe.com, donazione in attesa registrata', $c === 303 && str_starts_with($loc, 'https://checkout.stripe.com/') && ($don['status'] ?? '') === 'pending' && (int) $don['amount'] === 2550, "$c $loc");
        check('Checkout: importo, pagamento singolo (mensile non abilitato), consenso → campo nome, chiave di idempotenza',
            ($p['line_items'][0]['price_data']['unit_amount'] ?? '') === '2550' && ($p['mode'] ?? '') === 'payment' && ($p['submit_type'] ?? '') === 'donate'
            && ($p['custom_fields'][0]['key'] ?? '') === 'nome_pubblico' && ($p['metadata']['public'] ?? '') === '1' && !empty($calls[0]['idem'])
            && str_contains((string) ($p['success_url'] ?? ''), '/conferma-donazione/?session_id={CHECKOUT_SESSION_ID}'), json_encode($p));

        // Webhook firmato
        $sign = fn (string $payload, ?int $t = null, string $secret = '') => 't=' . ($t ??= time()) . ',v1=' . hash_hmac('sha256', "$t.$payload", $secret ?: $whsec);
        $event = fn (string $id, string $type, array $obj, bool $live = false) => json_encode(['id' => $id, 'type' => $type, 'livemode' => $live, 'data' => ['object' => $obj]]);
        $evId = 'evt_test_' . bin2hex(random_bytes(6));
        $cleanup['events'][] = $evId;
        $pi = 'pi_test_' . bin2hex(random_bytes(6));
        $done = $event($evId, 'checkout.session.completed', ['id' => $don['session_id'], 'payment_status' => 'paid', 'amount_total' => 2550, 'payment_intent' => $pi,
            'metadata' => ['public' => '1'], 'custom_fields' => [['key' => 'nome_pubblico', 'text' => ['value' => '<b>Maria</b> R.']]]]);
        [$c] = $raw('/stripe/webhook', $done, ['Stripe-Signature: ' . $sign($done, null, 'whsec_sbagliato000000000000')]);
        [$c2] = $raw('/stripe/webhook', $done, ['Stripe-Signature: ' . $sign($done, time() - 600)]);
        [$c3] = $raw('/stripe/webhook', $done, []);
        check('webhook: firma errata, scaduta o assente → 400, nessuna modifica', $c === 400 && $c2 === 400 && $c3 === 400 && DB::value('SELECT status FROM gf_donations WHERE id = ?', [$don['id']]) === 'pending', "$c $c2 $c3");
        $liveEv = $event('evt_test_' . bin2hex(random_bytes(6)), 'checkout.session.completed', ['id' => $don['session_id'], 'payment_status' => 'paid'], true);
        [$c] = $raw('/stripe/webhook', $liveEv, ['Stripe-Signature: ' . $sign($liveEv)]);
        check('webhook: evento live firmato con il segreto test → 400', $c === 400, (string) $c);
        [$c, $b] = $raw('/stripe/webhook', $done, ['Stripe-Signature: ' . $sign($done)]);
        $row = DB::one('SELECT * FROM gf_donations WHERE id = ?', [$don['id']]);
        check('webhook: pagamento confermato, nome pubblico ripulito', $c === 200 && $row['status'] === 'paid' && $row['payment_intent'] === $pi && $row['public_name'] === 'Maria R.', "$c $b " . json_encode($row));
        DB::run("UPDATE gf_donations SET status = 'pending' WHERE id = ?", [$don['id']]);
        [$c, $b] = $raw('/stripe/webhook', $done, ['Stripe-Signature: ' . $sign($done)]);
        check('webhook: stesso evento ripetuto → 200 ma non riapplicato (idempotenza)', $c === 200 && str_contains($b, 'già elaborato') && DB::value('SELECT status FROM gf_donations WHERE id = ?', [$don['id']]) === 'pending', $b);
        DB::run("UPDATE gf_donations SET status = 'paid' WHERE id = ?", [$don['id']]);

        $sub = 'sub_test_' . bin2hex(random_bytes(4));
        DB::run('UPDATE gf_donations SET subscription_id = ? WHERE id = ?', [$sub, $don['id']]);
        $inv = 'in_test_' . bin2hex(random_bytes(4));
        foreach ([1, 2] as $k) {
            $e = 'evt_test_' . bin2hex(random_bytes(6));
            $cleanup['events'][] = $e;
            $ip = $event($e, 'invoice.paid', ['id' => $inv, 'billing_reason' => 'subscription_cycle', 'subscription' => $sub, 'amount_paid' => 2550, 'currency' => 'eur', 'payment_intent' => 'pi_test_r']);
            $raw('/stripe/webhook', $ip, ['Stripe-Signature: ' . $sign($ip)]);
        }
        $renewals = DB::all('SELECT id, public_name, recurring FROM gf_donations WHERE invoice_id = ?', [$inv]);
        foreach ($renewals as $rr) {
            $cleanup['donations'][] = (int) $rr['id'];
        }
        check('webhook: rinnovo mensile registrato una volta sola, con il nome del donatore', count($renewals) === 1 && $renewals[0]['public_name'] === 'Maria R.' && (int) $renewals[0]['recurring'] === 1);

        // Rimborso dal pannello
        @unlink($mockLog);
        req($sj, 'POST', "/admin/donazioni/{$don['id']}/rimborso", ['_csrf' => $st, 'confirm' => 'si']);
        check('rimborso senza conferma scritta → nessuna chiamata', !$mockCalls() && DB::value('SELECT status FROM gf_donations WHERE id = ?', [$don['id']]) === 'paid');
        req($sj, 'POST', "/admin/donazioni/{$don['id']}/rimborso", ['_csrf' => $st, 'confirm' => 'RIMBORSA']);
        $calls = $mockCalls();
        check('rimborso: POST /v1/refunds sul payment intent, donazione rimborsata', ($calls[0]['p'] ?? '') === '/v1/refunds' && ($calls[0]['params']['payment_intent'] ?? '') === $pi
            && DB::value('SELECT status FROM gf_donations WHERE id = ?', [$don['id']]) === 'refunded');
        $e = 'evt_test_' . bin2hex(random_bytes(6));
        $cleanup['events'][] = $e;
        $rf = $event($e, 'charge.refunded', ['payment_intent' => 'pi_test_r', 'refunded' => true]);
        $raw('/stripe/webhook', $rf, ['Stripe-Signature: ' . $sign($rf)]);
        check('webhook charge.refunded (rimborso fatto dalla dashboard Stripe) → rimborsata', DB::value('SELECT status FROM gf_donations WHERE invoice_id = ?', [$inv]) === 'refunded');

        putenv('GF_STRIPE_API=http://127.0.0.1:8093');
        $err = \GF\Modules\Stripe::createWebhook('test');
        $wcall = $mockCalls()[count($mockCalls()) - 1] ?? [];
        check('configurazione via API: endpoint webhook creato con gli eventi necessari, segreto salvato', $err === null && ($wcall['p'] ?? '') === '/v1/webhook_endpoints'
            && str_ends_with((string) ($wcall['params']['url'] ?? ''), '/stripe/webhook') && count($wcall['params']['enabled_events'] ?? []) === count(\GF\Modules\Stripe::EVENTS)
            && str_starts_with(\GF\Modules\Stripe::secret('whsec', 'test'), 'whsec_') && \GF\Modules\Stripe::secret('whsec', 'test') !== $whsec, (string) $err);
        [$c, $html] = req((string) tempnam(sys_get_temp_dir(), 'gfmod'), 'GET', '/conferma-donazione/?session_id=x');
        check('pagina di ritorno /conferma-donazione/ disponibile', $c === 200 && str_contains($html, 'sostegno'));
    }

    if (module('collaborations')) {
        echo "Modulo collaborations: form pubblico e gestione\n";
        $origin = rtrim((string) Config::get('app.url'), '/');
        if (!DB::value("SELECT id FROM gf_pages WHERE slug = 'collabora'")) {
            $cleanup['pages'][] = DB::insert('gf_pages', ['slug' => 'collabora', 'title' => 'Collabora', 'body' => '<p>Scrivici.</p>', 'status' => 'published',
                'published_at' => date('Y-m-d H:i:s', time() - 60), 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
        }
        $limiter = new \GF\Core\RateLimiter(5, 3600);
        foreach (['::1', '127.0.0.1'] as $ip) {
            $limiter->clear("collab|$ip");
        }
        Cache::flush();
        $anon = (string) tempnam(sys_get_temp_dir(), 'gfmod');
        [$c, $html] = req($anon, 'GET', '/collabora/');
        [, , , $h2] = req($anon, 'GET', '/collabora/');
        check('pagina /collabora/: form con token firmato, mai servita dalla cache', $c === 200 && (bool) preg_match('/name="_t" value="\d{10}\.[a-f0-9]{64}"/', $html) && !str_contains($h2, 'X-GF-Cache'));
        $post = function (array $f, bool $withOrigin = true) use ($origin, &$base): array {
            $ch = curl_init("$base/collabora/invia");
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($f), CURLOPT_HEADER => true,
                CURLOPT_HTTPHEADER => $withOrigin ? ["Origin: $origin"] : []]);
            $r = (string) curl_exec($ch);
            $i = curl_getinfo($ch);
            curl_close($ch);
            preg_match('/^Location:\s*(.+)$/mi', substr($r, 0, $i['header_size']), $loc);
            return [$i['http_code'], substr($r, $i['header_size']), trim($loc[1] ?? '')];
        };
        $tok = \GF\Modules\Collaborations::token(time() - 10);
        $good = ['_t' => $tok, 'name' => '=HYPERLINK("x") Rossi', 'email' => 'Proposta@Example.test', 'presentation' => 'Sono una ricercatrice <b>di storia</b> locale.',
            'project' => 'Una serie di articoli sugli archivi sommersi della Campania.', 'privacy' => '1'];
        $count = fn () => (int) DB::value('SELECT COUNT(*) FROM gf_collaborations');
        $n0 = $count();
        [$c1] = $post($good, false);
        [$c2] = $post(['website' => 'http://spam'] + $good);
        [$c3] = $post(['_t' => \GF\Modules\Collaborations::token()] + $good);
        [$c4] = $post(['_t' => \GF\Modules\Collaborations::token(time() - 3 * 3600)] + $good);
        [$c5] = $post(['_t' => (time() - 10) . '.' . str_repeat('a', 64)] + $good);
        check('rifiutati: senza origine, honeypot, invio troppo rapido, token scaduto o falsificato', $c1 === 400 && $c2 === 400 && $c3 === 400 && $c4 === 400 && $c5 === 400 && $count() === $n0, "$c1 $c2 $c3 $c4 $c5");
        [$c, $html] = $post(['email' => 'non-una-mail', 'project' => 'corto', 'name' => '<script>alert(1)</script>Ugo', 'privacy' => ''] + $good);
        check('validazione server: errori mostrati, valori conservati ed escapati, nessun salvataggio', $c === 422 && str_contains($html, 'indirizzo email valido') && str_contains($html, 'almeno 20')
            && str_contains($html, 'consenso') && str_contains($html, '&lt;script&gt;') && !str_contains($html, '<script>alert(1)') && $count() === $n0, (string) $c);
        [$c, , $loc] = $post($good);
        $row = DB::one('SELECT * FROM gf_collaborations ORDER BY id DESC LIMIT 1');
        $cleanup['collabs'][] = (int) ($row['id'] ?? 0);
        check('proposta valida salvata (stato Nuova, HTML rimosso, email normalizzata) e conferma', $c === 303 && str_contains($loc, '/collabora/?inviata=1') && $row['status'] === 'new'
            && $row['presentation'] === 'Sono una ricercatrice di storia locale.' && $row['email'] === 'proposta@example.test', "$c $loc");
        $limiter->clear('collab|::1');
        $limiter->clear('collab|127.0.0.1');
        $codes = [];
        for ($i = 0; $i < 6; $i++) {
            $codes[] = $post(['email' => 'x'] + $good)[0];
        }
        check('limite: alla sesta proposta in un’ora dallo stesso IP → 429', $codes[5] === 429 && $codes[4] === 422, implode(',', $codes));
        $limiter->clear('collab|::1');
        $limiter->clear('collab|127.0.0.1');

        [$cj] = loginAs('editor');
        [$c] = req($cj, 'GET', '/admin/collaborazioni');
        [$c2] = req($cj, 'GET', "/admin/collaborazioni/{$row['id']}");
        [$c3] = req($cj, 'GET', '/admin/collaborazioni/esporta');
        check('editor: elenco, dettaglio ed esportazione → 403', $c === 403 && $c2 === 403 && $c3 === 403, "$c $c2 $c3");
        [$c] = req($anon, 'GET', '/admin/collaborazioni/esporta');
        check('anonimo: esportazione → login', $c === 303, (string) $c);
        [$aj, $at] = loginAs('admin');
        [$c, $html] = req($aj, 'GET', '/admin/collaborazioni?q=archivi');
        check('admin: elenco filtrato con la proposta, nome escapato', $c === 200 && str_contains($html, '/admin/collaborazioni/' . $row['id'] . '"') && str_contains($html, '=HYPERLINK(&quot;x&quot;) Rossi'));
        req($aj, 'POST', "/admin/collaborazioni/{$row['id']}", ['_csrf' => $at, 'status' => 'review', 'notes' => 'Da sentire a gennaio <b>!</b>']);
        $r2 = DB::one('SELECT status, admin_notes FROM gf_collaborations WHERE id = ?', [$row['id']]);
        check('admin: stato e note salvati', $r2['status'] === 'review' && $r2['admin_notes'] === 'Da sentire a gennaio !', json_encode($r2));
        [$c, $csv, , $h] = req($aj, 'GET', '/admin/collaborazioni/esporta?stato=review');
        check('esportazione CSV: allegato, BOM, formule neutralizzate', $c === 200 && str_contains($h, 'text/csv') && str_starts_with($csv, "\xEF\xBB\xBF") && str_contains($csv, '"\'=HYPERLINK(""x"") Rossi"'), substr($csv, 0, 200));
        $old = DB::insert('gf_collaborations', ['name' => 'Vecchia', 'email' => 'v@example.test', 'presentation' => 'x', 'project' => 'x', 'status' => 'archived',
            'consent_at' => date('Y-m-d H:i:s', strtotime('-40 days')), 'created_at' => date('Y-m-d H:i:s', strtotime('-40 days')), 'updated_at' => date('Y-m-d H:i:s')]);
        $cleanup['collabs'][] = $old;
        $savedRetention = DB::value("SELECT value FROM gf_settings WHERE name = 'collab_retention_days'");
        req($aj, 'POST', '/admin/collaborazioni', ['_csrf' => $at, 'retention' => '30']);
        [, $html] = req($aj, 'GET', '/admin/collaborazioni');
        check('conservazione: richieste oltre 30 giorni eliminate, la recente resta', !DB::value('SELECT id FROM gf_collaborations WHERE id = ?', [$old]) && DB::value('SELECT id FROM gf_collaborations WHERE id = ?', [$row['id']]) && str_contains($html, 'Eliminate automaticamente'));
        $savedRetention === null ? DB::run("DELETE FROM gf_settings WHERE name = 'collab_retention_days'") : \GF\Repositories\Settings::set('collab_retention_days', (string) $savedRetention);
        req($aj, 'POST', "/admin/collaborazioni/{$row['id']}", ['_csrf' => $at, 'action' => 'delete']);
        check('admin: eliminazione definitiva', !DB::value('SELECT id FROM gf_collaborations WHERE id = ?', [$row['id']]));
    }

    if (module('supporters')) {
        echo "Modulo supporters: schede, pagine, contenuti collegati\n";
        [$uj, $ut] = loginAs('author');
        [$c] = req($uj, 'GET', '/admin/sostenitori');
        check('autore: /admin/sostenitori → 403', $c === 403, (string) $c);
        [$sj2, $st2] = loginAs('editor');
        $nm = 'Libreria Prova ' . bin2hex(random_bytes(2));
        [, , $loc] = req($sj2, 'POST', '/admin/sostenitori', ['_csrf' => $st2, 'name' => $nm]);
        $sid = (int) preg_replace('#\D#', '', $loc);
        $cleanup['supporters'][] = $sid;
        $sp = DB::one('SELECT * FROM gf_supporters WHERE id = ?', [$sid]);
        [$c] = req((string) tempnam(sys_get_temp_dir(), 'gfmod'), 'GET', "/sostenitori/{$sp['slug']}/");
        check('nuova scheda nascosta: pagina pubblica 404', $sp && (int) $sp['visible'] === 0 && $c === 404, (string) $c);
        [$c, $eid] = saveEntry($sj2, $st2, ['title' => 'Sostenuto ' . bin2hex(random_bytes(2)), 'body' => '<p>Articolo</p>', 'status' => 'published']);
        req($sj2, 'POST', "/admin/sostenitori/$sid", ['_csrf' => $st2, 'name' => $nm, 'slug' => $sp['slug'], 'website' => 'javascript:alert(1)', 'visible' => '1']);
        check('sito non http(s) rifiutato', DB::value('SELECT visible FROM gf_supporters WHERE id = ?', [$sid]) == 0 && DB::value('SELECT website FROM gf_supporters WHERE id = ?', [$sid]) === null);
        req($sj2, 'POST', "/admin/sostenitori/$sid", ['_csrf' => $st2, 'name' => $nm, 'slug' => $sp['slug'] . '-nuovo', 'category' => 'Librerie', 'website' => 'https://libreria.example',
            'description' => '<p>Una libreria indipendente.</p><script>alert(1)</script>', 'visible' => '1', 'sort' => '2', 'entries' => [(string) $eid]]);
        $slug2 = $sp['slug'] . '-nuovo';
        Cache::flush();
        $guest = (string) tempnam(sys_get_temp_dir(), 'gfmod');
        [$c, $html] = req($guest, 'GET', "/sostenitori/$slug2/");
        check('pagina sostenitore: descrizione sanificata, link rel="sponsored", contenuto collegato', $c === 200 && str_contains($html, 'Una libreria indipendente.') && !str_contains($html, '<script>alert(1)')
            && str_contains($html, 'href="https://libreria.example" rel="sponsored noopener"') && str_contains($html, (string) DB::value('SELECT slug FROM gf_entries WHERE id = ?', [$eid])));
        [$c] = req($guest, 'GET', "/sostenitori/{$sp['slug']}/");
        check('slug cambiato → 301 al nuovo indirizzo', $c === 301, (string) $c);
        $now = date('Y-m-d H:i:s');
        $cleanup['donations'][] = DB::insert('gf_donations', ['amount' => 1234, 'currency' => 'eur', 'livemode' => 1, 'status' => 'paid', 'public_name' => 'Donatrice Pubblica', 'created_at' => $now, 'updated_at' => $now]);
        $cleanup['donations'][] = DB::insert('gf_donations', ['amount' => 500, 'currency' => 'eur', 'livemode' => 0, 'status' => 'paid', 'public_name' => 'Solo Test', 'created_at' => $now, 'updated_at' => $now]);
        $cleanup['donations'][] = DB::insert('gf_donations', ['amount' => 700, 'currency' => 'eur', 'livemode' => 1, 'status' => 'refunded', 'public_name' => 'Rimborsato', 'created_at' => $now, 'updated_at' => $now]);
        Cache::flush();
        [$c, $html] = req($guest, 'GET', '/sostenitori/');
        check('elenco: per categoria; donatori live pagati con consenso, senza importi', $c === 200 && str_contains($html, '>Librerie</h2>') && str_contains($html, $nm)
            && str_contains($html, 'Donatrice Pubblica') && !str_contains($html, 'Solo Test') && !str_contains($html, 'Rimborsato') && !str_contains($html, '12,34'));
        $eslug = DB::value('SELECT slug FROM gf_entries WHERE id = ?', [$eid]);
        [$c, $html] = req($guest, 'GET', "/blog/$eslug/");
        check('articolo collegato: riquadro «Con il sostegno di»', str_contains($html, 'Con il sostegno di') && str_contains($html, "/sostenitori/$slug2/"));
        DB::run('UPDATE gf_supporters SET visible = 0 WHERE id = ?', [$sid]);
        Cache::flush();
        [, $html] = req($guest, 'GET', "/blog/$eslug/");
        check('scheda nascosta: sparisce dagli articoli', !str_contains($html, 'Con il sostegno di'));
    }

    if (module('homesections')) {
        echo "Modulo homesections: sezioni della homepage dal pannello\n";
        $home = DB::one("SELECT id, data FROM gf_pages WHERE slug = 'home'");
        $cleanup['home'] = ['data' => $home['data'], 'sections' => DB::value("SELECT value FROM gf_settings WHERE name = 'home_sections'"), 'rev' => (int) DB::value('SELECT COALESCE(MAX(id), 0) FROM gf_revisions')];
        DB::run("DELETE FROM gf_settings WHERE name = 'home_sections'");
        DB::run("UPDATE gf_pages SET data = ? WHERE id = ?", [json_encode(['mission' => ''] + json_data($home['data']), JSON_UNESCAPED_UNICODE), $home['id']]);
        $home = DB::one("SELECT id, data FROM gf_pages WHERE slug = 'home'");
        Cache::flush();
        $guest = (string) tempnam(sys_get_temp_dir(), 'gfmod');
        $main = fn (string $html): string => preg_match('#<main.*?</main>#s', $html, $m) ? $m[0] : '';
        [$hj, $ht] = loginAs('admin');
        [$c, $eid] = saveEntry($hj, $ht, ['title' => 'Evidenza ' . bin2hex(random_bytes(2)), 'body' => '<p>Testo</p>', 'status' => 'published', 'featured' => '1']);
        $now = date('Y-m-d H:i:s');
        $termSlug = 'cat-prova-' . bin2hex(random_bytes(2));
        DB::run("INSERT INTO gf_terms (taxonomy, slug, name) VALUES ('category', ?, 'Archeologia Prova')", [$termSlug]);
        $cleanup['terms'][] = $tid = (int) DB::value("SELECT id FROM gf_terms WHERE taxonomy = 'category' AND slug = ?", [$termSlug]);
        DB::run('INSERT INTO gf_entry_terms (entry_id, term_id) VALUES (?, ?)', [$eid, $tid]);
        if (module('authors')) {
            $cleanup['authors'][] = $aid = DB::insert('gf_authors', ['slug' => 'autrice-home-' . bin2hex(random_bytes(2)), 'name' => 'Autrice Home', 'bio' => '<p>Storica <script>x</script>dell’arte.</p>', 'created_at' => $now, 'updated_at' => $now]);
            DB::run('INSERT INTO gf_entry_authors (entry_id, author_id, position) VALUES (?, ?, 0)', [$eid, $aid]);
        }
        Cache::flush();
        [$c, $html] = req($guest, 'GET', '/');
        $m = $main($html);
        $pos = fn (string $needle) => strpos($m, $needle);
        check('default: presentazione, recenti, evidenza, categorie, autori, collabora, sostegno nell’ordine; missione vuota nascosta',
            $c === 200 && $pos('h-hero') !== false && $pos('h-hero') < $pos('h-latest') && $pos('h-latest') < $pos('h-featured') && $pos('h-featured') < $pos('h-categories')
            && $pos('h-categories') < $pos('h-collaborate') && $pos('h-collaborate') < $pos('h-support') && !str_contains($m, 'h-mission')
            && (!module('authors') || ($pos('h-authors') > $pos('h-categories') && str_contains($m, 'Autrice Home') && !str_contains($m, '<script>x'))));
        check('articoli in card: categoria, titolo, «Apri l’articolo.»; fasce rossa e carta con separatori', substr_count($m, 'class="post-card ') >= 2 && str_contains($m, 'Apri l’articolo.')
            && str_contains($m, 'class="cat-pill" href="/category/' . $termSlug . '/"') && str_contains($m, 'band-red') && str_contains($m, 'class="shape shape-top fill-'));
        $ch = curl_init($base . '/contatti/?x=1');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_NOBODY => true, CURLOPT_HTTPHEADER => ['Host: www.localhost']]);
        $hdr = (string) curl_exec($ch);
        curl_close($ch);
        check('host con www. → 301 verso l’host configurato (stesso percorso e query)', str_contains($hdr, ' 301') && preg_match('#^Location: http://localhost(:\d+)?/contatti/\?x=1\s*$#mi', $hdr) === 1, strtok($hdr, "\n"));
        check('apertura: solo il nome, sfera decorativa su canvas, titolo h1, niente sipario né striscia scorrevole', str_contains($m, '<canvas class="orb-canvas" data-orb aria-hidden="true">') && !str_contains($m, 'cs-curtain')
            && str_contains($m, 'hero-grain') && str_contains($m, '<h1 id="h-hero"') && !str_contains($m, 'class="ticker"') && !str_contains($m, 'hero-lead'));
        check('footer con le diciture del sito originale', str_contains($html, 'is licensed under') && str_contains($html, 'Classe 42 della classificazione di Nizza')
            && str_contains($html, 'Copyright Disclaimer under section 107') && str_contains($html, 'Politica sulla gestione dei dati utente') && str_contains($html, 'href="/cookie-policy-ue/"'));
        check('categorie: link all’archivio con conteggio', str_contains($m, "/category/$termSlug/") && str_contains($m, 'Archeologia Prova'));
        [$c, $html] = req($guest, 'GET', "/category/$termSlug/");
        [$c2] = req($guest, 'GET', '/category/inesistente-xyz/');
        [$c3, , $loc3] = req($guest, 'GET', '/category/blog/');
        check('archivio categoria: articoli della categoria; categoria ignota 404; /category/blog/ → 301', $c === 200 && str_contains($html, (string) DB::value('SELECT slug FROM gf_entries WHERE id = ?', [$eid]))
            && $c2 === 404 && $c3 === 301 && str_contains($loc3, '/blog/'), "$c $c2 $c3");

        [$c, $form] = req($hj, 'GET', "/admin/pagine/{$home['id']}");
        check('pannello: la pagina Homepage mostra le sezioni con stato e ordine', $c === 200 && str_contains($form, 'Sezioni della homepage') && str_contains($form, 'name="sections[latest][on]"'));
        $post = ['_csrf' => csrf($form), 'title' => 'Homepage', 'sort' => '0'];
        foreach (json_data($home['data']) as $k => $v) {
            $post["data[$k]"] = is_string($v) ? $v : '';
        }
        $post['data[mission]'] = '<p>Riportare a galla la cultura.</p><script>alert(1)</script>';
        foreach (\GF\Modules\HomeSections::config() as $i => $s) {
            $post["sections[{$s['key']}][order]"] = (string) (($i + 1) * 10);
            if ($s['key'] !== 'latest') {
                $post["sections[{$s['key']}][on]"] = '1';
            }
        }
        $post['sections[collaborate][order]'] = '1';
        $post['sections[mission][order]'] = '2';
        [$c] = req($hj, 'POST', "/admin/pagine/{$home['id']}", $post);
        [, $html] = req($guest, 'GET', '/');
        $m = $main($html);
        $pos = fn (string $needle) => strpos($m, $needle);
        check('dopo il salvataggio (senza svuotare a mano la cache): collabora in cima, poi missione; recenti disattivati',
            $c === 303 && $pos('h-collaborate') !== false && $pos('h-collaborate') < $pos('h-mission') && $pos('h-mission') < $pos('h-hero') && !str_contains($m, 'h-latest'), (string) $c);
        check('missione: HTML sanificato', str_contains($m, 'Riportare a galla la cultura.') && !str_contains($m, 'alert(1)'));
        $all = $post;
        foreach (\GF\Modules\HomeSections::config() as $s) {
            unset($all["sections[{$s['key']}][on]"]);
        }
        $all['sections[bogus][on]'] = '1';
        req($hj, 'POST', "/admin/pagine/{$home['id']}", $all);
        [, $html] = req($guest, 'GET', '/');
        $saved = array_column(json_data(DB::value("SELECT value FROM gf_settings WHERE name = 'home_sections'")), 'key');
        check('tutte disattivate: resta un h1 per l’accessibilità; chiavi sconosciute ignorate', str_contains($html, '<h1 class="sr-only">') && !in_array('bogus', $saved, true) && !str_contains($main($html), 'h-featured'));
        [$ej4, $et4] = loginAs('author');
        [$c] = req($ej4, 'POST', "/admin/pagine/{$home['id']}", ['_csrf' => $et4] + $post);
        check('autore: modifica della homepage → 403', $c === 403, (string) $c);
    }

    if (module('menu')) {
        echo "Modulo menu: menu principale modificabile dal pannello, con tendine
";
        $cleanup['menu'] = DB::value("SELECT value FROM gf_settings WHERE name = 'menu'");
        $guest = (string) tempnam(sys_get_temp_dir(), 'gfmod');
        [$mj, $mt] = loginAs('editor');
        [$c, $form] = req($mj, 'GET', '/admin/menu');
        check('editor: GET /admin/menu → 200 con la tabella delle voci', $c === 200 && str_contains($form, 'name="m[0][label]"') && str_contains($form, '<datalist id="menu-urls">'), (string) $c);
        $rows = ['_csrf' => csrf($form),
            'm[0][label]' => 'Home.', 'm[0][url]' => '/', 'm[0][sort]' => '10',
            'm[1][label]' => 'Argomenti.', 'm[1][url]' => '', 'm[1][sort]' => '20',
            'm[2][label]' => 'Sotto <b>voce</b>', 'm[2][url]' => '/category/letteratura/', 'm[2][sort]' => '30', 'm[2][sub]' => '1',
            'm[3][label]' => 'Podcast prova.', 'm[3][url]' => '/podcast/', 'm[3][sort]' => '15',
            'm[4][label]' => 'Esterno', 'm[4][url]' => 'https://example.org/', 'm[4][sort]' => '40'];
        [$c] = req($mj, 'POST', '/admin/menu', $rows);
        $saved = json_data(DB::value("SELECT value FROM gf_settings WHERE name = 'menu'"));
        check('salvataggio: ordine per numero, sottovoce agganciata alla voce precedente, HTML tolto dalle etichette',
            $c === 303 && array_column($saved, 'label') === ['Home.', 'Podcast prova.', 'Argomenti.', 'Esterno'] && ($saved[2]['children'][0]['label'] ?? '') === 'Sotto voce', json_encode($saved, JSON_UNESCAPED_UNICODE));
        [, $html] = req($guest, 'GET', '/');
        check('sito: menu salvato (senza svuotare a mano la cache), tendina con pulsante, link esterno in nuova scheda',
            str_contains($html, '>Podcast prova.</a>') && str_contains($html, '<button type="button" class="nav-parent" aria-expanded="false">Argomenti.</button>')
            && str_contains($html, '<ul class="nav-sub">') && str_contains($html, 'href="https://example.org/" rel="noopener" target="_blank"'));
        foreach (['javascript:alert(1)' => 'URL javascript:', '//evil.example/' => 'URL senza schema', 'pagina' => 'percorso relativo'] as $bad => $what) {
            [$c, $body] = req($mj, 'POST', '/admin/menu', ['_csrf' => csrf($form), 'm[0][label]' => 'X', 'm[0][url]' => $bad, 'm[0][sort]' => '1']);
            check("rifiutato: $what", $c === 200 && str_contains($body, 'alert error') && json_data(DB::value("SELECT value FROM gf_settings WHERE name = 'menu'")) === $saved, (string) $c);
        }
        [$c, $body] = req($mj, 'POST', '/admin/menu', ['_csrf' => csrf($form), 'm[0][label]' => 'Vuota', 'm[0][url]' => '', 'm[0][sort]' => '1']);
        check('voce principale senza indirizzo e senza sottovoci → errore', $c === 200 && str_contains($body, 'aggiungi delle sottovoci'));
        [$aj5, $at5] = loginAs('author');
        [$c] = req($aj5, 'GET', '/admin/menu');
        [$c2] = req($aj5, 'POST', '/admin/menu', ['_csrf' => $at5] + $rows);
        check('autore: menu → 403 (lettura e salvataggio)', $c === 403 && $c2 === 403, "$c $c2");
        [$c] = req($mj, 'POST', '/admin/menu', ['_csrf' => csrf($form), 'reset' => '1']);
        [, $html] = req($guest, 'GET', '/');
        $pageMenu = array_column(\GF\Repositories\Content::menu(), 'title');
        check('«Ripristina dalle pagine»: torna il menu delle pagine con «Nel menu»', $c === 303 && !str_contains($html, 'Podcast prova.') && ($pageMenu === [] || str_contains($html, '>' . e($pageMenu[0]) . '</a>')));
        [$c, $html] = req($guest, 'GET', '/podcast/');
        check('pagina /podcast/: archivio episodi (anche vuoto) con il tema', $c === 200 && str_contains($html, 'page-title') && (str_contains($html, 'pod-player') || str_contains($html, 'empty-note')), (string) $c);

        if (module('homesections')) {
            echo "Categorie del blog: gestione, sottocategorie, articoli collegati, menu automatico e scelta dal pannello\n";
            $sfx = bin2hex(random_bytes(3));
            [$c, $page] = req($mj, 'GET', '/admin/categorie');
            check('editor: GET /admin/categorie → 200 con il form', $c === 200 && str_contains($page, 'name="parent_id"'), (string) $c);
            req($mj, 'POST', '/admin/categorie', ['_csrf' => csrf($page), 'name' => "Prova Madre $sfx"]);
            $madre = DB::one("SELECT * FROM gf_terms WHERE taxonomy = 'category' AND slug = ?", ["prova-madre-$sfx"]);
            $cleanup['terms'][] = (int) ($madre['id'] ?? 0);
            req($mj, 'POST', '/admin/categorie', ['_csrf' => csrf($page), 'name' => "Prova Figlia $sfx", 'parent_id' => (string) ($madre['id'] ?? '')]);
            $figlia = DB::one("SELECT * FROM gf_terms WHERE taxonomy = 'category' AND slug = ?", ["prova-figlia-$sfx"]);
            $cleanup['terms'][] = (int) ($figlia['id'] ?? 0);
            check('creazione: categoria principale e sottocategoria con la madre', $madre && $figlia && $madre['parent_id'] === null && (int) $figlia['parent_id'] === (int) $madre['id']);
            req($mj, 'POST', '/admin/categorie', ['_csrf' => csrf($page), 'name' => "Nipote $sfx", 'parent_id' => (string) $figlia['id']]);
            req($mj, 'POST', '/admin/categorie', ['_csrf' => csrf($page), 'name' => "Prova Madre $sfx"]);
            req($mj, 'POST', '/admin/categorie', ['_csrf' => csrf($page), 'name' => 'Blog']);
            check('rifiutati: terzo livello, indirizzo doppio, indirizzo riservato',
                !DB::value("SELECT id FROM gf_terms WHERE slug IN (?, 'blog') AND taxonomy = 'category'", ["nipote-$sfx"])
                && (int) DB::value("SELECT COUNT(*) FROM gf_terms WHERE taxonomy = 'category' AND name = ?", ["Prova Madre $sfx"]) === 1);

            [, $form] = req($mj, 'GET', '/admin/contenuti/post/nuovo');
            check('editor dell’articolo: caselle delle categorie, sottocategoria rientrata', str_contains($form, 'name="categories[]" value="' . $figlia['id'] . '"') && str_contains($form, 'class="check is-sub"'));
            [, $pid] = saveEntry($mj, csrf($form), ['title' => "Articolo categorie $sfx", 'body' => '<p>Testo.</p>', 'status' => 'published', 'categories_sent' => '1', 'categories' => [(string) $figlia['id']]]);
            $linked = fn () => \GF\Modules\Categories::forEntry((int) $pid);
            check('articolo collegato alla sottocategoria', $linked() === [(int) $figlia['id']], json_encode($linked()));
            [, $html] = req($guest, 'GET', "/category/prova-madre-$sfx/");
            [, $html2] = req($guest, 'GET', "/category/prova-figlia-$sfx/");
            check('archivio: la madre mostra anche gli articoli della sottocategoria', str_contains($html, "Articolo categorie $sfx") && str_contains($html2, "Articolo categorie $sfx"));
            [, $form] = req($mj, 'GET', "/admin/contenuti/post/$pid");
            saveEntry($mj, csrf($form), ['title' => "Articolo categorie $sfx", 'body' => '<p>Testo.</p>', 'status' => 'published', 'categories_sent' => '1'], $pid);
            check('togliendo le spunte l’articolo esce dalla categoria (resta pubblicato)', $linked() === [] && DB::value('SELECT status FROM gf_entries WHERE id = ?', [$pid]) === 'published');

            [, $form] = req($mj, 'GET', '/admin/menu');
            check('menu: colonna «Tutte le categorie» e selettore «Aggiungi una categoria»', str_contains($form, 'name="m[0][auto]"') && str_contains($form, 'name="add_category"'));
            req($mj, 'POST', '/admin/menu', ['_csrf' => csrf($form), 'm[0][label]' => 'Home.', 'm[0][url]' => '/', 'm[0][sort]' => '10',
                'm[1][label]' => 'Argomenti.', 'm[1][url]' => '', 'm[1][sort]' => '20', 'm[1][auto]' => '1']);
            [, $html] = req($guest, 'GET', '/');
            check('menu automatico: «Argomenti.» senza sottovoci elenca tutte le categorie, le sottocategorie rientrate',
                str_contains($html, ">Argomenti.</button>") && str_contains($html, 'href="/category/prova-madre-' . $sfx . '/"') && str_contains($html, '<li class="is-sub"><a href="/category/prova-figlia-' . $sfx . '/"'));
            [, $form] = req($mj, 'GET', '/admin/menu');
            req($mj, 'POST', '/admin/menu', ['_csrf' => csrf($form), 'add_category' => (string) $madre['id'], 'position' => 'main']);
            req($mj, 'POST', '/admin/menu', ['_csrf' => csrf($form), 'add_category' => (string) $figlia['id'], 'position' => '0']);
            $saved = json_data(DB::value("SELECT value FROM gf_settings WHERE name = 'menu'"));
            $last = end($saved);
            check('«Aggiungi una categoria»: voce principale con le sue sottocategorie, oppure sottovoce di una voce scelta',
                $last['label'] === "Prova Madre $sfx" && ($last['children'][0]['url'] ?? '') === "/category/prova-figlia-$sfx/"
                && ($saved[0]['children'][0]['label'] ?? '') === "Prova Figlia $sfx" && !empty($saved[1]['auto']), json_encode($saved, JSON_UNESCAPED_UNICODE));
            [$c] = req($aj5, 'GET', '/admin/categorie');
            check('autore: categorie → 403', $c === 403, (string) $c);
            [, $page] = req($mj, 'GET', '/admin/categorie/' . $madre['id']);
            req($mj, 'POST', '/admin/categorie/' . $madre['id'], ['_csrf' => csrf($page), 'action' => 'delete']);
            check('eliminando la madre la sottocategoria diventa principale',
                !\GF\Modules\Categories::find((int) $madre['id']) && \GF\Modules\Categories::find((int) $figlia['id'])['parent_id'] === null);
        }
    }

    if (isset(SITE['import'])) {
        echo "Importer WXR: pagine Elementor, note Gutenberg, redirect (tests/fixtures/wxr-elementor.xml)\n";
        $fixture = __DIR__ . '/fixtures/wxr-elementor.xml';
        $cleanup['import'] = true;
        $countAll = fn () => DB::value("SELECT CONCAT((SELECT COUNT(*) FROM gf_pages), '/', (SELECT COUNT(*) FROM gf_entries), '/', (SELECT COUNT(*) FROM gf_redirects), '/', (SELECT COUNT(*) FROM gf_terms), '/', (SELECT COUNT(*) FROM gf_media))");
        $before = $countAll();
        $dry = (new \GF\Import\WxrImporter(PUBLIC_PATH . '/media', null, true))->import($fixture);
        check('--dry-run: report completo, nessuna modifica al DB', $before === $countAll() && in_array('page: test-imp-pagina', $dry['imported'], true), "$before → " . $countAll());
        // Immagine usata nel testo già presente tra i media: deve entrare nella libreria.
        @mkdir(PUBLIC_PATH . '/media/uploads/2099/01', 0755, true);
        file_put_contents(PUBLIC_PATH . '/media/uploads/2099/01/test-imp-foto.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
        $rep = (new \GF\Import\WxrImporter(PUBLIC_PATH . '/media'))->import($fixture);
        $lib = DB::one("SELECT mime, width, original_url FROM gf_media WHERE path = 'uploads/2099/01/test-imp-foto.png'");
        check('file usato nel testo → libreria media (tipo, dimensioni, URL originale)', ($lib['mime'] ?? '') === 'image/png' && (int) $lib['width'] === 1
            && str_ends_with((string) $lib['original_url'], '/wp-content/uploads/2099/01/test-imp-foto.png'), json_encode($lib));
        $pg = DB::one("SELECT * FROM gf_pages WHERE slug = 'test-imp-pagina'");
        $b = (string) ($pg['body'] ?? '');
        check('pagina Elementor: titolo senza punto e senza h1 doppio; stili, form, script e pulsanti di condivisione rimossi',
            $pg && $pg['title'] === 'test-imp-pagina' && !str_contains($b, 'test-imp-pagina.') && !preg_match('/<style|<form|<script|alert\(1\)|Whatsapp|<input/i', $b), $pg['title'] ?? '');
        check('video: URL nudo → embed; segnaposto Vimeo di Elementor scartato', str_contains($b, '<figure data-embed="youtube:deTmwOh3KEE"></figure>') && !str_contains($b, '235215203')
            && in_array('page/test-imp-pagina: embed segnaposto di Elementor https://vimeo.com/235215203', $rep['skipped'], true));
        check('testo libero → paragrafi; citazione Elementor → blockquote con autore; bibliografia a mano → una voce per paragrafo; link di fila → elenco',
            str_contains($b, '<blockquote><p>Citazione del testimonial.</p><p>Autore della citazione dal libro "Titolo" (Autore 2001) ¹</p></blockquote>') && str_contains($b, '<p>¹Rossi, Mario, 2001. <i>Un libro</i>. Editore.</p>')
            && str_contains($b, '<p>² Bianchi, Anna, 2002. <i>Un altro</i>. Editore.</p>') && (bool) preg_match('#<ul><li><a href="https://www.instagram.com/esempio/"[^>]*>Instagram</a></li><li><a href="https://t.me/esempio"#', $b), $b);
        check('link interno verso URL reindirizzato riscritto (/progetto/ → /progetto2/); immagine → /media/uploads/',
            str_contains($b, 'href="/progetto2/"') && str_contains($b, 'src="/media/uploads/2099/01/test-imp-foto.png"'));
        check('SEO: descrizione scritta a mano importata, titolo-modello AIOSEO ignorato', $pg['seo_description'] === 'Descrizione scritta a mano.' && $pg['seo_title'] === null);
        check('pagina con solo moduli GiveWP non importata', !DB::value("SELECT id FROM gf_pages WHERE slug = 'test-imp-give'"));
        $art = DB::one("SELECT * FROM gf_entries WHERE type = 'post' AND slug = 'test-imp-articolo'");
        $cleanup['entries'][] = (int) $art['id'];
        $ad = json_data($art['data']);
        check('articolo: note Gutenberg → modulo footnotes (testo sanificato), titolo «Bibliografia» e blocco note rimossi',
            str_contains((string) $art['body'], '<sup data-note="aaaa1111-2222-3333-4444-555566667777"></sup>') && !str_contains((string) $art['body'], 'Bibliografia')
            && ($ad['notes'][0]['id'] ?? '') === 'aaaa1111-2222-3333-4444-555566667777' && str_contains($ad['notes'][0]['text'] ?? '', '<em>Opera</em>') && !str_contains($ad['notes'][0]['text'] ?? '', 'script'), (string) $art['body']);
        check('articolo: data originale, estratto, categoria e tag, copertina',
            $art['published_at'] === '2024-02-03 09:00:00' && $art['excerpt'] === 'Estratto di prova.' && $art['cover_media_id']
            && (int) DB::value("SELECT COUNT(*) FROM gf_entry_terms et JOIN gf_terms t ON t.id = et.term_id WHERE et.entry_id = ? AND t.slug IN ('test-imp-cat', 'test-imp-tag')", [$art['id']]) === 2);
        $au = DB::one('SELECT a.slug FROM gf_authors a JOIN gf_entry_authors ea ON ea.author_id = a.id WHERE ea.entry_id = ?', [$art['id']]);
        check('autore WordPress → profilo autore collegato', ($au['slug'] ?? '') !== '' && str_starts_with($au['slug'], 'autrice-import-test'));
        $guest = (string) tempnam(sys_get_temp_dir(), 'gfmod');
        $codes = [];
        foreach (['/2024/02/03/test-imp-articolo/' => '/blog/test-imp-articolo/', '/author/testimp/' => "/autori/{$au['slug']}/", '/category/test-imp-cat/feed/' => '/feed/',
            '/wp-content/uploads/2099/01/test-imp-foto.png' => '/media/uploads/2099/01/test-imp-foto.png'] as $from => $to) {
            [$c, , $loc] = req($guest, 'GET', $from);
            $codes[] = $c === 301 && str_ends_with($loc, $to) ? 'ok' : "$from=$c $loc";
        }
        check('redirect 301: permalink datato, autore, feed categoria, upload', $codes === ['ok', 'ok', 'ok', 'ok'], implode(', ', $codes));
        [$c, $html] = req($guest, 'GET', '/test-imp-pagina/');
        [$c2, $html2] = req($guest, 'GET', '/tag/test-imp-tag/');
        check('pagina importata (video con consenso anche nelle pagine) e archivio tag pubblici', $c === 200 && str_contains($html, 'Dopo il video.')
            && str_contains($html, 'data-embed-src="https://www.youtube-nocookie.com/embed/deTmwOh3KEE"') && $c2 === 200 && str_contains($html2, 'Articolo Import Test'), "$c $c2");
        $again = (new \GF\Import\WxrImporter(PUBLIC_PATH . '/media'))->import($fixture);
        check('reimportazione idempotente (nessun duplicato)', (int) DB::value("SELECT COUNT(*) FROM gf_pages WHERE slug = 'test-imp-pagina'") === 1
            && (int) DB::value("SELECT COUNT(*) FROM gf_entries WHERE slug = 'test-imp-articolo'") === 1 && (int) DB::value("SELECT COUNT(*) FROM gf_authors WHERE name = 'Autrice Import Test'") === 1);
    }
} finally {
    if (!empty($cleanup['import'])) {
        DB::run("DELETE FROM gf_pages WHERE slug LIKE 'test-imp-%'");
        DB::run("DELETE FROM gf_entries WHERE slug LIKE 'test-imp-%'");
        DB::run("DELETE FROM gf_terms WHERE slug LIKE 'test-imp-%'");
        DB::run("DELETE FROM gf_authors WHERE name = 'Autrice Import Test'");
        DB::run("DELETE FROM gf_media WHERE path LIKE 'uploads/2099/%'");
        @unlink(PUBLIC_PATH . '/media/uploads/2099/01/test-imp-foto.png');
        @rmdir(PUBLIC_PATH . '/media/uploads/2099/01');
        @rmdir(PUBLIC_PATH . '/media/uploads/2099');
        DB::run("DELETE FROM gf_redirects WHERE source LIKE '%test-imp-%' OR source LIKE '/wp-content/uploads/2099/%' OR source = '/author/testimp/'");
    }
    if (array_key_exists('menu', $cleanup)) {
        DB::run("DELETE FROM gf_settings WHERE name = 'menu'");
        if ($cleanup['menu'] !== null) {
            DB::insert('gf_settings', ['name' => 'menu', 'value' => $cleanup['menu']]);
        }
        Cache::flush();
    }
    if (isset($cleanup['home'])) {
        DB::run("UPDATE gf_pages SET data = ? WHERE slug = 'home'", [$cleanup['home']['data']]);
        DB::run("DELETE FROM gf_revisions WHERE entity = 'page' AND id > ?", [$cleanup['home']['rev']]);
        DB::run("DELETE FROM gf_settings WHERE name = 'home_sections'");
        if ($cleanup['home']['sections'] !== null) {
            DB::insert('gf_settings', ['name' => 'home_sections', 'value' => $cleanup['home']['sections']]);
        }
    }
    foreach ($cleanup['terms'] ?? [] as $id) {
        DB::run('DELETE FROM gf_terms WHERE id = ?', [$id]);
    }
    foreach ($cleanup['collabs'] ?? [] as $id) {
        DB::run('DELETE FROM gf_collaborations WHERE id = ?', [$id]);
    }
    foreach ($cleanup['supporters'] ?? [] as $id) {
        DB::run('DELETE FROM gf_supporters WHERE id = ?', [$id]);
    }
    DB::run("DELETE FROM gf_redirects WHERE source LIKE '/sostenitori/libreria-prova-%'");
    foreach ($cleanup['pages'] ?? [] as $id) {
        DB::run('DELETE FROM gf_pages WHERE id = ?', [$id]);
    }
    foreach ($cleanup['donations'] ?? [] as $id) {
        DB::run('DELETE FROM gf_donations WHERE id = ?', [$id]);
    }
    if (!empty($cleanup['stripe'])) {
        DB::run("DELETE FROM gf_settings WHERE name LIKE 'stripe\\_%'");
        foreach ($savedSettings as $s) {
            DB::insert('gf_settings', $s);
        }
        foreach ($cleanup['events'] ?? [] as $id) {
            DB::run('DELETE FROM gf_stripe_events WHERE event_id = ?', [$id]);
        }
        if (!empty($cleanup['page'])) {
            DB::run('DELETE FROM gf_pages WHERE id = ?', [$cleanup['page']]);
        }
    }
    foreach ($cleanup['entries'] as $id) {
        DB::run('DELETE FROM gf_entries WHERE id = ?', [$id]);
        DB::run("DELETE FROM gf_revisions WHERE entity = 'entry' AND entity_id = ?", [$id]);
    }
    foreach ($cleanup['users'] as $id) {
        DB::run('DELETE FROM gf_authors WHERE user_id = ?', [$id]);
        DB::run('DELETE FROM gf_users WHERE id = ?', [$id]);
    }
    foreach ($cleanup['authors'] as $id) {
        DB::run('DELETE FROM gf_authors WHERE id = ?', [$id]);
    }
    foreach ($cleanup['media'] as $m) {
        @unlink(PUBLIC_PATH . '/media/' . $m['path']);
        DB::run('DELETE FROM gf_media WHERE id = ?', [$m['id']]);
    }
    DB::run("DELETE FROM gf_redirects WHERE source LIKE '/blog/articolo-%'");
    Cache::flush();
}
echo $fails ? "\n$fails test falliti\n" : "\nTutti i test superati\n";
exit($fails ? 1 : 0);
