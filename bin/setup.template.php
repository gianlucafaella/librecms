<?php
declare(strict_types=1);

/**
 * __PRODUCT__ — estrazione guidata (Modalità B), versione __VERSION__.
 * Da usare SOLO se il pannello dell'hosting non permette di estrarre lo ZIP.
 * Caricare questo file e __ZIP_NAME__ nella stessa cartella (es. public_html), aprire https://dominio/setup.php.
 *
 * Sicurezza: richiede HTTPS e il token di installazione; estrae unicamente l'archivio prodotto dalla build
 * (hash SHA-256 fissato qui sotto), controlla dimensioni, numero di file, percorsi (no path traversal / ZIP Slip / link)
 * e spazio libero; al termine elimina l'archivio e se stesso. Se il CMS è già presente non fa nulla.
 */
const ZIP_NAME = '__ZIP_NAME__';
const ZIP_SHA256 = '__ZIP_SHA256__';
const TOKEN_VERIFIER = '__TOKEN_VERIFIER__';
const MAX_FILES = 5000;
const MAX_UNCOMPRESSED = 200 * 1024 * 1024;
const MAX_ATTEMPTS = 10;

header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'");
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

function page(string $title, string $body, int $status = 200): never
{
    http_response_code($status);
    echo '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . htmlspecialchars($title) . '</title>'
        . '<style>body{font:16px/1.6 system-ui,sans-serif;background:#111;color:#EFEEEB;display:grid;place-items:center;min-height:100vh;margin:0;padding:1rem}'
        . 'main{max-width:520px;width:100%;background:#191919;border:1px solid #333;border-radius:16px;padding:2rem}h1{font-size:1.3rem;margin-top:0}'
        . 'input{width:100%;padding:.7rem;border-radius:8px;border:1px solid #555;background:#111;color:inherit;font:inherit;box-sizing:border-box}'
        . 'button{margin-top:1rem;padding:.7rem 1.3rem;border:0;border-radius:999px;background:#C0392F;color:#fff;font:inherit;cursor:pointer}'
        . '.err{color:#EC6A5F}.ok{color:#7fd1a0}code{font-size:.9em}</style></head><body><main><h1>' . htmlspecialchars($title) . '</h1>' . $body . '</main></body></html>';
    exit;
}

$dir = __DIR__;

// 1. Già installato/estratto: lo script si disattiva.
if (is_file($dir . '/index.php') || is_dir($dir . '/app')) {
    page('Setup disattivato', '<p>Il CMS è già presente in questa cartella. Elimina <code>setup.php</code> dal server.</p>', 410);
}

// 2. Solo HTTPS (eccetto test in locale).
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
$loopback = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
if (!$https && !$loopback) {
    page('HTTPS richiesto', '<p class="err">Apri questa pagina con <strong>https://</strong>. Attiva prima il certificato SSL dal pannello dell’hosting.</p>', 403);
}

// 3. Requisiti.
$problems = [];
if (version_compare(PHP_VERSION, '__PHP_MIN__', '<')) {
    $problems[] = 'PHP __PHP_MIN__ o superiore (attuale ' . PHP_VERSION . ')';
}
if (!class_exists('ZipArchive')) {
    $problems[] = 'estensione PHP zip (ZipArchive)';
}
if (!is_writable($dir)) {
    $problems[] = 'cartella scrivibile da PHP';
}
$zipPath = $dir . '/' . ZIP_NAME;
if (!is_file($zipPath)) {
    $problems[] = 'file ' . ZIP_NAME . ' caricato nella stessa cartella di setup.php';
}
if ($problems) {
    page('Requisiti mancanti', '<p class="err">Serve:</p><ul><li>' . implode('</li><li>', array_map('htmlspecialchars', $problems)) . '</li></ul>', 500);
}

// 4. Limite ai tentativi del token (file fuori dalla document root).
$stateFile = sys_get_temp_dir() . '/gf-setup-' . hash('sha256', $dir) . '.json';
$state = json_decode((string) @file_get_contents($stateFile), true);
if (!is_array($state) || time() - ($state['start'] ?? 0) > 900) {
    $state = ['start' => time(), 'count' => 0];
}
if ($state['count'] >= MAX_ATTEMPTS) {
    page('Troppi tentativi', '<p class="err">Troppi tentativi con token errato. Riprova tra 15 minuti.</p>', 429);
}

// Pacchetto pubblico (TOKEN_VERIFIER vuoto): il token viene generato qui, in un file PHP che il web non può leggere;
// chi ha accesso FTP lo apre e lo copia. Così solo il proprietario dello spazio può avviare l'estrazione.
$tokenFile = $dir . '/setup-token.php';
$verifier = TOKEN_VERIFIER;
if ($verifier === '') {
    // Codice breve (16 caratteri senza simboli ambigui): se il file manca, ricaricare la pagina ne crea uno nuovo.
    if (!is_file($tokenFile)) {
        $chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $code = '';
        for ($i = 0; $i < 16; $i++) {
            $code .= $chars[random_int(0, 31)];
        }
        $code = implode('-', str_split($code, 4));
        @file_put_contents($tokenFile, "<?php http_response_code(404); exit; ?>\n\n    CODICE DI ESTRAZIONE __PRODUCT__\n\n    $code\n\n"
            . "    Copialo nella pagina setup.php. Vale una sola volta: questo file si cancella da solo dopo l'estrazione.\n", LOCK_EX);
        @chmod($tokenFile, 0600);
    }
    preg_match('/\b([2-9A-HJ-NP-Z]{4}(?:-[2-9A-HJ-NP-Z]{4}){3})\b/', (string) @file_get_contents($tokenFile), $m) || page('Errore', '<p class="err">Impossibile creare setup-token.php: controlla che la cartella sia scrivibile.</p>', 500);
    $verifier = hash('sha256', str_replace('-', '', $m[1]));
}
$form = TOKEN_VERIFIER === ''
    ? '<p>Per dimostrare che lo spazio web è tuo serve un codice, che si trova in un file appena creato accanto a <code>setup.php</code>.</p>'
        . '<ol><li>Apri il <strong>File Manager</strong> del tuo hosting (o un programma FTP).</li><li>Nella cartella dove hai caricato <code>setup.php</code>, apri il file <code>setup-token.php</code>.</li>'
        . '<li>Copia il codice di 16 caratteri (simile a <code>K7QM-2XPA-9HTD-R4WN</code>) e incollalo qui sotto. Maiuscole, spazi e trattini non contano.</li></ol>'
        . '<p>Verranno estratti i file di <code>' . htmlspecialchars(ZIP_NAME) . '</code> e si aprirà la procedura di installazione. Se hai cancellato il file per errore, ricarica questa pagina.</p>'
        . '<form method="post"><label>Codice<input name="token" required autocomplete="off" spellcheck="false" autofocus placeholder="XXXX-XXXX-XXXX-XXXX"></label><button>Verifica ed estrai</button></form>'
    : '<p>Inserisci il token di installazione consegnato insieme al pacchetto. Verranno estratti i file di <code>' . htmlspecialchars(ZIP_NAME) . '</code> e si aprirà la procedura di installazione.</p>'
        . '<form method="post"><label>Token di installazione<input name="token" required autocomplete="off" spellcheck="false" autofocus></label><button>Verifica ed estrai</button></form>';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    page('Installazione __PRODUCT__', $form);
}

$token = trim((string) ($_POST['token'] ?? ''));
if (TOKEN_VERIFIER === '') {
    $token = strtoupper((string) preg_replace('/[\s\-]+/', '', $token));
}
if ($token === '' || !hash_equals($verifier, hash('sha256', $token))) {
    $state['count']++;
    @file_put_contents($stateFile, json_encode($state), LOCK_EX);
    page('Installazione __PRODUCT__', '<p class="err">' . (TOKEN_VERIFIER === '' ? 'Codice non valido: controlla di averlo copiato tutto (16 caratteri).' : 'Token non valido.') . '</p>' . $form, 403);
}

// 5. Integrità e autenticità: l'archivio deve essere esattamente quello prodotto dalla build.
if (!hash_equals(ZIP_SHA256, (string) hash_file('sha256', $zipPath))) {
    page('Archivio non valido', '<p class="err">' . htmlspecialchars(ZIP_NAME) . ' non corrisponde al pacchetto atteso (file corrotto, incompleto o sostituito). Ricaricalo in modalità binaria.</p>', 422);
}

$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
    page('Archivio non valido', '<p class="err">Impossibile aprire l’archivio.</p>', 422);
}
if ($zip->numFiles > MAX_FILES) {
    page('Archivio non valido', '<p class="err">Troppi file nell’archivio.</p>', 422);
}

// 6. Controllo di ogni voce prima di scrivere qualsiasi file.
$entries = [];
$total = 0;
for ($i = 0; $i < $zip->numFiles; $i++) {
    $st = $zip->statIndex($i);
    $name = (string) $st['name'];
    if ($name === '' || str_contains($name, '\\') || str_contains($name, "\0") || $name[0] === '/' || preg_match('#^[a-zA-Z]:|(^|/)\.\.(/|$)|//#', $name)) {
        page('Archivio non valido', '<p class="err">Percorso non ammesso: ' . htmlspecialchars($name) . '</p>', 422);
    }
    if ($zip->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === ZipArchive::OPSYS_UNIX && (($attr >> 16) & 0170000) === 0120000) {
        page('Archivio non valido', '<p class="err">Collegamenti simbolici non ammessi.</p>', 422);
    }
    $total += $st['size'];
    if ($total > MAX_UNCOMPRESSED) {
        page('Archivio non valido', '<p class="err">Contenuto decompresso oltre il limite.</p>', 422);
    }
    $entries[$i] = $name;
}
$free = @disk_free_space($dir);
if ($free !== false && $free < $total * 2) {
    page('Spazio insufficiente', '<p class="err">Spazio su disco insufficiente per l’estrazione.</p>', 507);
}

// 7. Estrazione manuale (nessun file fuori dalla cartella, nessun link).
$base = realpath($dir);
foreach ($entries as $i => $name) {
    $target = $base . '/' . $name;
    if (str_ends_with($name, '/')) {
        @mkdir($target, 0755, true);
        continue;
    }
    $parent = dirname($target);
    if (!is_dir($parent) && !@mkdir($parent, 0755, true)) {
        page('Errore', '<p class="err">Impossibile creare ' . htmlspecialchars(dirname($name)) . '.</p>', 500);
    }
    $real = realpath($parent);
    if ($real === false || ($real !== $base && !str_starts_with($real, $base . DIRECTORY_SEPARATOR))) {
        page('Archivio non valido', '<p class="err">Percorso fuori dalla cartella: ' . htmlspecialchars($name) . '</p>', 422);
    }
    $in = $zip->getStream($name);
    $out = @fopen($target, 'xb');
    if (!$in || !$out || stream_copy_to_stream($in, $out) === false) {
        page('Errore', '<p class="err">Scrittura non riuscita: ' . htmlspecialchars($name) . '</p>', 500);
    }
    fclose($in);
    fclose($out);
}
$zip->close();

// 8. Pulizia e disattivazione: via l'archivio e questo script, poi il wizard.
@unlink($zipPath);
@unlink($stateFile);
@unlink($tokenFile);
$selfDeleted = @unlink(__FILE__);
if (!$selfDeleted) {
    page('File estratti', '<p class="ok">Estrazione completata.</p><p class="err">Non è stato possibile eliminare setup.php: cancellalo ora via FTP (resta comunque disattivato).</p><p><a href="install/" style="color:#EC6A5F">Prosegui con l’installazione →</a></p>');
}
header('Location: install/', true, 303);
exit;
