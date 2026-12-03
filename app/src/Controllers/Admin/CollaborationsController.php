<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Core\Audit;
use GF\Core\Auth;
use GF\Core\Database as DB;
use GF\Core\Response;
use GF\Modules\Collaborations;
use GF\Repositories\Settings;

/** Modulo collaborations: gestione delle proposte (dati personali: solo amministratori). */
final class CollaborationsController extends Base
{
    public function index(): Response
    {
        if (!Auth::isAdmin()) {
            return $this->forbidden();
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') { // periodo di conservazione
            $days = (int) $this->in('retention');
            if ($days < 30 || $days > 3650) {
                return $this->back('/admin/collaborazioni', 'Conservazione: da 30 a 3650 giorni.', 'error');
            }
            Settings::set('collab_retention_days', (string) $days);
            Audit::log('collab.retention', "$days giorni");
            \GF\Core\Cache::contentChanged();
            return $this->back('/admin/collaborazioni', 'Periodo di conservazione aggiornato.');
        }
        $purged = Collaborations::purge();
        if ($purged) {
            Audit::log('collab.purge', "$purged richieste oltre il periodo di conservazione");
        }
        [$where, $args] = $this->filters();
        return $this->view('collaborations', [
            'rows' => DB::all("SELECT id, name, email, status, created_at, LEFT(project, 160) AS preview FROM gf_collaborations $where ORDER BY id DESC LIMIT 500", $args),
            'status' => $_GET['stato'] ?? '', 'q' => $_GET['q'] ?? '', 'retention' => Collaborations::retentionDays(), 'purged' => $purged,
            'counts' => array_column(DB::all('SELECT status, COUNT(*) AS n FROM gf_collaborations GROUP BY status'), 'n', 'status'),
        ], 'Collaborazioni');
    }

    public function edit(int $id): Response
    {
        if (!Auth::isAdmin()) {
            return $this->forbidden();
        }
        $c = DB::one('SELECT * FROM gf_collaborations WHERE id = ?', [$id]);
        if (!$c) {
            return (new DashboardController())->notFound();
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if ($this->in('action') === 'delete') {
                DB::run('DELETE FROM gf_collaborations WHERE id = ?', [$id]);
                Audit::log('collab.delete', "#$id");
                return $this->back('/admin/collaborazioni', 'Richiesta eliminata definitivamente.');
            }
            $status = $this->in('status');
            if (!isset(Collaborations::STATUSES[$status])) {
                return $this->back("/admin/collaborazioni/$id", 'Stato non valido.', 'error');
            }
            DB::run('UPDATE gf_collaborations SET status = ?, admin_notes = ?, updated_at = NOW() WHERE id = ?', [$status, mb_substr(strip_tags($this->in('notes')), 0, 5000) ?: null, $id]);
            Audit::log('collab.update', "#$id → $status");
            return $this->back("/admin/collaborazioni/$id", 'Salvato.');
        }
        return $this->view('collaboration', ['c' => $c], 'Proposta di ' . $c['name']);
    }

    /** Esportazione CSV dei risultati filtrati: dati personali, quindi serve una conferma d'identità recente. */
    public function export(): Response
    {
        if (!Auth::isAdmin()) {
            return $this->forbidden();
        }
        if ($r = $this->needsReauth('/admin/collaborazioni')) {
            return $r;
        }
        [$where, $args] = $this->filters();
        $rows = DB::all("SELECT * FROM gf_collaborations $where ORDER BY id DESC", $args);
        Audit::log('collab.export', count($rows) . ' righe');
        return new Response(Collaborations::csv($rows), 200, ['Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="collaborazioni-' . date('Y-m-d') . '.csv"', 'Cache-Control' => 'no-store']);
    }

    private function filters(): array
    {
        $where = [];
        $args = [];
        $status = (string) ($_GET['stato'] ?? '');
        if (isset(Collaborations::STATUSES[$status])) {
            $where[] = 'status = ?';
            $args[] = $status;
        } elseif ($status === '') {
            $where[] = "status <> 'archived'"; // le archiviate solo filtrando per stato
        }
        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(name LIKE ? OR email LIKE ? OR project LIKE ?)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            array_push($args, $like, $like, $like);
        }
        return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $args];
    }
}
