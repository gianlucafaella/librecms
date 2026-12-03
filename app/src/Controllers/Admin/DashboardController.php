<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Core\Audit;
use GF\Core\Auth;
use GF\Core\Cache;
use GF\Core\Database as DB;
use GF\Core\Migrator;
use GF\Core\Response;

final class DashboardController extends Base
{
    public function index(): Response
    {
        if (WelcomeController::pending()) {
            return Response::redirect('/admin/benvenuto', 303); // primo accesso dopo l'installazione
        }
        $stats = [];
        foreach (DB::all("SELECT type,
                SUM(status = 'published' AND published_at <= NOW()) AS live,
                SUM(status = 'published' AND published_at > NOW()) AS scheduled,
                SUM(status = 'draft') AS drafts
            FROM gf_entries GROUP BY type") as $row) {
            $stats[$row['type']] = $row;
        }
        $db = DB::pdo()->query('SELECT VERSION()')->fetchColumn();
        $system = [
            ['PHP', PHP_VERSION, version_compare(PHP_VERSION, SITE['php_min'], '>=')],
            ['Database', (string) $db, true],
            ['CMS', GF_VERSION, true],
            ['Migrazioni in sospeso', (string) count((new Migrator(DB::pdo()))->pending()), !(new Migrator(DB::pdo()))->pending()],
            ['Installer bloccato', is_file(CONFIG_PATH . '/install.verifier') ? 'Verificatore presente' : 'Sì', !is_file(CONFIG_PATH . '/install.verifier')],
            ['HTTPS', is_https() ? 'Attivo' : 'Non attivo', is_https()],
            ['Spazio libero', $this->bytes((float) @disk_free_space(APP_PATH)), true],
        ];
        return $this->view('dashboard', [
            'stats' => $stats,
            'pages' => (int) DB::value('SELECT COUNT(*) FROM gf_pages'),
            'media' => (int) DB::value('SELECT COUNT(*) FROM gf_media'),
            'recent' => DB::all('SELECT id, type, title, status, published_at, updated_at FROM gf_entries ORDER BY updated_at DESC LIMIT 8'),
            'drafts' => DB::all("SELECT id, type, title, updated_at FROM gf_entries WHERE status = 'draft' ORDER BY updated_at DESC LIMIT 5"),
            'cache' => Cache::stats(),
            'system' => $system,
            'logins' => DB::all("SELECT a.action, a.ip, a.created_at, u.email FROM gf_audit_log a LEFT JOIN gf_users u ON u.id = a.user_id WHERE a.action LIKE 'login.%' ORDER BY a.id DESC LIMIT 6"),
            'codesLeft' => Auth::remainingCodes(Auth::id()),
        ], 'Dashboard');
    }

    public function log(): Response
    {
        if (!Auth::isAdmin()) {
            return $this->forbidden();
        }
        $page = max(1, (int) ($_GET['pagina'] ?? 1));
        $rows = DB::all('SELECT a.*, u.email FROM gf_audit_log a LEFT JOIN gf_users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 50 OFFSET ' . (($page - 1) * 50));
        return $this->view('log', ['rows' => $rows, 'page' => $page, 'more' => count($rows) === 50], 'Registro attività');
    }

    public function flushCache(): Response
    {
        $n = Cache::flush();
        Audit::log('cache.flush', "$n pagine");
        return $this->back('/admin', "Cache svuotata ($n pagine).");
    }

    public function notFound(): Response
    {
        return $this->view('message', ['text' => 'Pagina non trovata.'], 'Non trovato', 404);
    }

    private function bytes(float $b): string
    {
        foreach (['B', 'KB', 'MB', 'GB', 'TB'] as $u) {
            if ($b < 1024) {
                return round($b, 1) . " $u";
            }
            $b /= 1024;
        }
        return round($b, 1) . ' PB';
    }
}
