<?php
declare(strict_types=1);

namespace GF\Controllers;

use GF\Core\Config;
use GF\Core\Crypto;
use GF\Core\Csrf;
use GF\Core\Database;
use GF\Core\Edition;
use GF\Core\Migrator;
use GF\Core\RateLimiter;
use GF\Core\Response;
use GF\Core\Session;
use GF\Core\Totp;
use GF\Core\View;
use GF\Install\Checks;
use GF\Install\DbInspector;
use GF\Install\Starter;
use PDO;

/**
 * Installer web in 8 passaggi. Accesso protetto da token monouso (nel codice c'è solo il suo hash),
 * rate limiting persistente e CSRF. Dopo il completamento /install risponde 404.
 */
final class InstallController
{
    public const STEPS = [1 => 'Benvenuto', 'Compatibilità', 'Database', 'Struttura', 'Sito', 'Amministratore', 'Verifica', 'Fine'];

    public const TOKEN_FILE = 'install-token.php';

    private array $s;

    public function handle(string $method, string $path): Response
    {
        Session::start('gf_install');
        $_SESSION['install'] ??= ['authed' => false, 'reached' => 1];
        $this->s = &$_SESSION['install'];

        if (!preg_match('#^/install(?:/(\d))?/?$#', $path, $m)) {
            return Response::redirect('/install/');
        }
        $step = (int) ($m[1] ?? 1);
        if ($step < 1 || $step > 8) {
            return Response::redirect('/install/');
        }
        if ($step > 1 && !$this->s['authed']) {
            return Response::redirect('/install/');
        }
        if ($step > $this->s['reached']) {
            return Response::redirect('/install/' . $this->s['reached']);
        }

        $error = null;
        if ($method === 'POST') {
            if (!Csrf::check()) {
                $error = 'Sessione scaduta o richiesta non valida. Riprova.';
            } else {
                $result = $this->{'post' . $step}();
                if ($result instanceof Response) {
                    return $result;
                }
                $error = $result;
            }
        }
        $data = $this->{'view' . $step}();
        return Response::html(View::render('install/step' . $step, $data + ['error' => $error, 'step' => $step, 's' => $this->s], 'install'));
    }

    private function advance(int $to): Response
    {
        $this->s['reached'] = max($this->s['reached'], $to);
        return Response::redirect('/install/' . $to);
    }

    private function pdo(): PDO
    {
        $pdo = Database::connect($this->s['db']);
        Database::set($pdo);
        return $pdo;
    }

    // 1 — Benvenuto e token --------------------------------------------------
    private function view1(): array
    {
        // Pacchetto pubblico (SITE['install_token'] = 'file'): il token nasce sul server e si legge dal file manager o via FTP.
        // Il file è PHP che termina subito: anche se la cartella fosse raggiungibile dal web non mostra nulla.
        // Codice breve (16 caratteri senza simboli ambigui, 80 bit): se il file manca (es. cancellato) ricaricare la pagina ne crea uno nuovo.
        $fileMode = (SITE['install_token'] ?? '') === 'file';
        if ($fileMode && !is_file(CONFIG_PATH . '/' . self::TOKEN_FILE) && is_writable(CONFIG_PATH)) {
            $code = '';
            for ($i = 0; $i < 16; $i++) {
                $code .= self::CODE_CHARS[random_int(0, strlen(self::CODE_CHARS) - 1)];
            }
            $code = implode('-', str_split($code, 4));
            file_put_contents(CONFIG_PATH . '/' . self::TOKEN_FILE, "<?php http_response_code(404); exit; ?>\n\n"
                . '    CODICE DI INSTALLAZIONE ' . SITE['product'] . "\n\n    $code\n\n"
                . "    Copialo nella pagina di installazione (/install/ del tuo sito).\n"
                . "    Vale una sola volta: questo file si cancella da solo a fine installazione.\n", LOCK_EX);
            file_put_contents(CONFIG_PATH . '/install.verifier', 'sha256:' . hash('sha256', self::normalizeCode($code)) . "\n", LOCK_EX);
        }
        // Percorso del file come lo vede chi usa il file manager: a partire dalla cartella che contiene il sito (es. public_html/app/config/…).
        $rel = null;
        if ($fileMode && is_file(CONFIG_PATH . '/' . self::TOKEN_FILE)) {
            $from = str_replace('\\', '/', dirname(PUBLIC_PATH));
            $file = str_replace('\\', '/', CONFIG_PATH . '/' . self::TOKEN_FILE);
            $rel = str_starts_with($file, $from . '/') ? substr($file, strlen($from) + 1) : 'app/config/' . self::TOKEN_FILE;
        }
        return ['hasVerifier' => is_file(CONFIG_PATH . '/install.verifier'), 'tokenFile' => $rel];
    }

    private const CODE_CHARS = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    /** Codice generato sul server: maiuscole, spazi e trattini non contano. */
    private static function normalizeCode(string $code): string
    {
        return strtoupper((string) preg_replace('/[\s\-]+/', '', $code));
    }

    private function post1(): Response|string
    {
        $limiter = new RateLimiter(5, 900);
        $key = 'install-token|' . client_ip();
        if (!$limiter->hit($key)) {
            return 'Troppi tentativi. Riprova tra 15 minuti.';
        }
        $verifier = @file_get_contents(CONFIG_PATH . '/install.verifier');
        $token = trim((string) ($_POST['token'] ?? ''));
        if ((SITE['install_token'] ?? '') === 'file') {
            $token = self::normalizeCode($token);
        }
        if ($verifier === false || !str_starts_with($verifier, 'sha256:')) {
            return 'Verificatore del token mancante: il pacchetto non è valido.';
        }
        if ($token === '' || !hash_equals(trim(substr($verifier, 7)), hash('sha256', $token))) {
            return ((SITE['install_token'] ?? '') === 'file' ? 'Codice non valido: controlla di averlo copiato tutto (16 caratteri).' : 'Token di installazione non valido.');
        }
        $limiter->clear($key);
        Session::regenerate();
        $this->s['authed'] = true;
        return $this->advance(2);
    }

    // 2 — Compatibilità ------------------------------------------------------
    private function view2(): array
    {
        $checks = Checks::run($this->baseUrl());
        return ['checks' => $checks, 'blocking' => (bool) array_filter($checks, fn ($c) => $c['status'] === 'fail')];
    }

    private function post2(): Response|string
    {
        $blocking = array_filter(Checks::run($this->baseUrl()), fn ($c) => $c['status'] === 'fail');
        return $blocking ? 'Risolvi i controlli non superati prima di proseguire.' : $this->advance(3);
    }

    // 3 — Database -----------------------------------------------------------
    private function view3(): array
    {
        return ['db' => $this->s['db'] ?? ['host' => 'localhost', 'port' => 3306, 'name' => '', 'user' => ''], 'inspect' => $this->s['inspect'] ?? null];
    }

    private function post3(): Response|string
    {
        $db = [
            'host' => trim((string) ($_POST['host'] ?? '')),
            'port' => (int) ($_POST['port'] ?? 3306),
            'name' => trim((string) ($_POST['name'] ?? '')),
            'user' => trim((string) ($_POST['user'] ?? '')),
            'pass' => (string) ($_POST['pass'] ?? ''),
        ];
        if ($db['pass'] === '' && isset($this->s['db']['pass'])) {
            $db['pass'] = $this->s['db']['pass'];
        }
        if ($db['host'] === '' || $db['name'] === '' || $db['user'] === '' || !preg_match('/^[A-Za-z0-9_$-]+$/', $db['name'])) {
            return 'Compila host, nome database (lettere, numeri, _ e -) e utente.';
        }
        if (!extension_loaded('pdo_mysql')) {
            return 'Estensione PDO_MYSQL non disponibile.';
        }
        try {
            $pdo = Database::connect($db);
        } catch (\PDOException $e) {
            unset($this->s['inspect']);
            return 'Connessione non riuscita: ' . $e->getMessage() . '. Il database deve essere già creato dal pannello dell’hosting.';
        }
        $this->s['db'] = $db;
        $this->s['inspect'] = DbInspector::inspect($pdo);
        if (!$this->s['inspect']['ok']) {
            return 'Il database non è compatibile: l’installazione è bloccata.';
        }
        if (isset($_POST['continue'])) {
            return $this->advance(4);
        }
        return Response::redirect('/install/3');
    }

    // 4 — Migrazioni ---------------------------------------------------------
    private function view4(): array
    {
        $m = new Migrator($this->pdo());
        return ['available' => array_keys($m->available()), 'applied' => $m->applied()];
    }

    private function post4(): Response|string
    {
        try {
            (new Migrator($this->pdo()))->migrate();
        } catch (\Throwable $e) {
            return 'Errore durante le migrazioni: ' . $e->getMessage() . ' — Puoi correggere e rieseguire: i passi già completati vengono saltati.';
        }
        return $this->advance(5);
    }

    // 5 — Sito ---------------------------------------------------------------
    private function view5(): array
    {
        return ['site' => $this->s['site'] ?? ['url' => $this->baseUrl(), 'name' => SITE['name'], 'email' => '', 'timezone' => 'Europe/Rome', 'locale' => 'it_IT', 'edition' => ''],
            'zones' => \DateTimeZone::listIdentifiers(\DateTimeZone::EUROPE), 'editions' => SITE['editions'] ?? []];
    }

    private function post5(): Response|string
    {
        $site = [
            'url' => rtrim(trim((string) ($_POST['url'] ?? '')), '/'),
            'name' => trim((string) ($_POST['name'] ?? '')),
            'email' => trim((string) ($_POST['email'] ?? '')),
            'timezone' => (string) ($_POST['timezone'] ?? 'Europe/Rome'),
            'locale' => 'it_IT',
            'edition' => (string) ($_POST['edition'] ?? ''),
        ];
        $this->s['site'] = $site;
        if (Edition::configurable() && !isset(SITE['editions'][$site['edition']])) {
            return 'Scegli la configurazione del sito: Portfolio, Blog, Podcast o Negozio.';
        }
        if (!filter_var($site['url'], FILTER_VALIDATE_URL) || !preg_match('#^https?://#', $site['url'])) {
            return 'Indirizzo del sito non valido.';
        }
        if ($site['name'] === '' || !filter_var($site['email'], FILTER_VALIDATE_EMAIL)) {
            return 'Inserisci titolo del sito ed email amministrativa valida.';
        }
        if (!in_array($site['timezone'], \DateTimeZone::listIdentifiers(), true)) {
            return 'Fuso orario non valido.';
        }
        $this->pdo();
        $st = Database::pdo()->prepare('INSERT INTO gf_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)');
        $st->execute(['site_name', $site['name']]);
        $st->execute(['admin_email', $site['email']]);
        if (Edition::configurable()) {
            // Configurazione: moduli predefiniti, loro tabelle e contenuti iniziali (pagine, menu). Ripetibile.
            try {
                Edition::save($site['edition'], SITE['editions'][$site['edition']]['default']);
                (new Migrator(Database::pdo()))->migrate();
                Starter::apply($site['edition'], $site['name']);
                \GF\Services\LegalPages::generate();
            } catch (\Throwable $e) {
                return 'Errore nella preparazione della configurazione: ' . $e->getMessage();
            }
        }
        return $this->advance(6);
    }

    // 6 — Amministratore + 2FA obbligatoria ----------------------------------
    private function view6(): array
    {
        $a = $this->s['admin'] ?? null;
        $uri = $a && empty($a['done']) ? Totp::uri($a['secret'], $a['email'], (string) ($this->s['site']['name'] ?? 'CMS')) : null;
        return ['admin' => $a, 'uri' => $uri];
    }

    private function post6(): Response|string
    {
        $a = $this->s['admin'] ?? null;
        $phase = $_POST['phase'] ?? '';

        if ($phase === 'account') {
            $email = trim((string) ($_POST['email'] ?? ''));
            $name = trim((string) ($_POST['name'] ?? ''));
            $pass = (string) ($_POST['password'] ?? '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '') {
                return 'Email o nome non validi.';
            }
            if ($msg = self::passwordProblem($pass, $email)) {
                return $msg;
            }
            if ($pass !== ($_POST['password2'] ?? '')) {
                return 'Le password non coincidono.';
            }
            $this->s['admin'] = ['email' => $email, 'name' => $name, 'hash' => Crypto::hashPassword($pass), 'secret' => Totp::generateSecret()];
            return Response::redirect('/install/6');
        }

        if ($phase === 'totp' && $a && empty($a['done'])) {
            $limiter = new RateLimiter(10, 900);
            $key = 'install-totp|' . client_ip();
            if (!$limiter->hit($key)) {
                return 'Troppi tentativi. Riprova tra 15 minuti.';
            }
            $step = Totp::verify($a['secret'], (string) ($_POST['code'] ?? ''));
            if ($step === null) {
                return 'Codice non valido. Controlla l’ora del dispositivo e riprova.';
            }
            Crypto::generateKeyFile();
            $pdo = $this->pdo();
            $pdo->beginTransaction();
            try {
                $now = date('Y-m-d H:i:s');
                $userId = Database::insert('gf_users', [
                    'email' => $a['email'], 'display_name' => $a['name'], 'password_hash' => $a['hash'], 'role' => 'admin',
                    'totp_secret_enc' => Crypto::encrypt($a['secret']), 'totp_enabled' => 1, 'totp_last_step' => $step,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                $codes = [];
                for ($i = 0; $i < 10; $i++) {
                    $code = strtoupper(bin2hex(random_bytes(3)) . '-' . bin2hex(random_bytes(3)));
                    $codes[] = $code;
                    Database::insert('gf_recovery_codes', ['user_id' => $userId, 'code_hash' => password_hash($code, PASSWORD_DEFAULT), 'created_at' => $now]);
                }
                Database::insert('gf_audit_log', ['user_id' => $userId, 'action' => 'install.admin_created', 'detail' => '2FA attivata', 'ip' => client_ip(), 'created_at' => $now]);
                $pdo->commit();
            } catch (\Throwable $e) {
                $pdo->rollBack();
                return str_contains($e->getMessage(), 'Duplicate') ? 'Esiste già un utente con questa email.' : 'Errore: ' . $e->getMessage();
            }
            $limiter->clear($key);
            // Il segreto in chiaro non resta in sessione.
            $this->s['admin'] = ['email' => $a['email'], 'done' => true, 'codes' => $codes];
            return Response::redirect('/install/6');
        }

        if ($phase === 'codes' && !empty($a['done'])) {
            if (empty($_POST['saved'])) {
                return 'Conferma di aver salvato i codici di recupero.';
            }
            unset($this->s['admin']['codes']);
            return $this->advance(7);
        }
        return 'Richiesta non valida.';
    }

    public static function passwordProblem(string $pass, string $email = ''): ?string
    {
        if (mb_strlen($pass) < 12) {
            return 'La password deve avere almeno 12 caratteri.';
        }
        $classes = (int) preg_match('/[a-z]/', $pass) + (int) preg_match('/[A-Z]/', $pass) + (int) preg_match('/\d/', $pass) + (int) preg_match('/[^A-Za-z0-9]/', $pass);
        if ($classes < 3) {
            return 'Usa almeno tre tipi di caratteri tra minuscole, maiuscole, numeri e simboli.';
        }
        if ($email !== '' && stripos($pass, strstr($email, '@', true)) !== false) {
            return 'La password non deve contenere il nome dell’email.';
        }
        return null;
    }

    // 7 — Verifica finale ----------------------------------------------------
    private function view7(): array
    {
        $this->writeConfig();
        $pdo = $this->pdo();
        $results = [];
        $tables = $pdo->query("SHOW TABLES LIKE 'gf\\_%'")->fetchAll(PDO::FETCH_COLUMN);
        $results[] = ['Tabelle del database', count($tables) >= 12 ? 'ok' : 'fail', count($tables) . ' tabelle'];
        $pending = (new Migrator($pdo))->pending();
        $results[] = ['Migrazioni applicate', $pending ? 'fail' : 'ok', $pending ? 'In sospeso: ' . implode(', ', array_keys($pending)) : 'Tutte'];
        $admins = (int) $pdo->query("SELECT COUNT(*) FROM gf_users WHERE role = 'admin' AND totp_enabled = 1")->fetchColumn();
        $results[] = ['Amministratore con 2FA', $admins > 0 ? 'ok' : 'fail', ''];
        $results[] = ['File di configurazione', is_file(CONFIG_PATH . '/config.php') ? 'ok' : 'fail', ''];
        try {
            $u = $pdo->query('SELECT totp_secret_enc FROM gf_users ORDER BY id LIMIT 1')->fetchColumn();
            Crypto::decrypt((string) $u);
            $results[] = ['Chiave di cifratura 2FA (separata dal DB)', 'ok', ''];
        } catch (\Throwable $e) {
            $results[] = ['Chiave di cifratura 2FA (separata dal DB)', 'fail', $e->getMessage()];
        }
        foreach (Checks::run($this->baseUrl()) as $c) {
            if ($c['group'] === 'Verifiche HTTP reali' || $c['label'] === 'HTTPS attivo') {
                $results[] = [$c['label'], $c['status'], $c['detail']];
            }
        }
        return ['results' => $results, 'blocking' => (bool) array_filter($results, fn ($r) => $r[1] === 'fail')];
    }

    private function post7(): Response|string
    {
        if ($this->view7()['blocking']) {
            return 'Alcune verifiche non sono superate.';
        }
        return $this->advance(8);
    }

    // 8 — Completamento: blocco definitivo dell'installer --------------------
    private function view8(): array
    {
        if (!Config::isInstalled()) {
            $this->pdo();
            Database::insert('gf_audit_log', ['user_id' => null, 'action' => 'install.completed', 'detail' => GF_VERSION, 'ip' => client_ip(), 'created_at' => date('Y-m-d H:i:s')]);
            if (Edition::configurable()) {
                \GF\Repositories\Settings::set('welcome', 'pending'); // presentazione guidata al primo accesso
            }
            file_put_contents(CONFIG_PATH . '/installed.lock', date('c') . "\n", LOCK_EX);
            @unlink(CONFIG_PATH . '/install.verifier');
            @unlink(CONFIG_PATH . '/' . self::TOKEN_FILE);
        }
        $url = $this->s['site']['url'] ?? '/';
        Session::destroy();
        return ['siteUrl' => $url];
    }

    private function post8(): Response|string
    {
        return Response::redirect('/');
    }

    // -----------------------------------------------------------------------
    private function writeConfig(): void
    {
        Config::write(CONFIG_PATH . '/config.php', [
            'db' => $this->s['db'],
            'app' => [
                'url' => $this->s['site']['url'],
                'timezone' => $this->s['site']['timezone'],
                'locale' => 'it_IT',
                'debug' => false,
                'trust_proxy' => false,
            ],
            'cache' => ['enabled' => true],
        ]);
    }

    private function baseUrl(): string
    {
        $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        return (is_https() ? 'https' : 'http') . '://' . $host;
    }
}
