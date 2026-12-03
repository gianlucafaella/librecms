<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Core\Audit;
use GF\Core\Auth;
use GF\Core\Database as DB;
use GF\Core\Response;
use GF\Modules\Orders;

/**
 * Modulo shop nel pannello (solo amministratori): elenco ordini con filtro per stato e ricerca,
 * scheda dell'ordine con conferma del bonifico, cambio di stato (stock e email gestiti da Orders) e spedizione con tracking.
 */
final class OrdersController extends Base
{
    private const PER_PAGE = 30;

    private function admin(): bool
    {
        return (Auth::user()['role'] ?? '') === 'admin';
    }

    public function index(): Response
    {
        if (!$this->admin()) {
            return $this->forbidden();
        }
        $status = is_string($_GET['stato'] ?? null) && isset(Orders::STATUSES[$_GET['stato']]) ? $_GET['stato'] : '';
        $q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 100) : '';
        $page = max(1, (int) ($_GET['pagina'] ?? 1));
        $where = ['1 = 1'];
        $args = [];
        if ($status !== '') {
            $where[] = 'status = ?';
            $args[] = $status;
        }
        if ($q !== '') {
            $where[] = '(number LIKE ? OR email LIKE ?)';
            array_push($args, '%' . addcslashes($q, '%_\\') . '%', '%' . addcslashes(mb_strtolower($q), '%_\\') . '%');
        }
        $sql = implode(' AND ', $where);
        $total = (int) DB::value("SELECT COUNT(*) FROM gf_orders WHERE $sql", $args);
        $rows = DB::all("SELECT id, number, status, email, billing, total, payment_method, created_at FROM gf_orders WHERE $sql ORDER BY id DESC LIMIT "
            . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE), $args);
        $counts = array_column(DB::all('SELECT status, COUNT(*) n FROM gf_orders GROUP BY status'), 'n', 'status');
        return $this->view('orders', ['rows' => $rows, 'counts' => $counts, 'status' => $status, 'q' => $q, 'page' => $page,
            'pages' => max(1, (int) ceil($total / self::PER_PAGE))], 'Ordini');
    }

    public function show(int $id): Response
    {
        if (!$this->admin()) {
            return $this->forbidden();
        }
        $o = DB::one('SELECT * FROM gf_orders WHERE id = ?', [$id]);
        if (!$o) {
            return (new DashboardController())->notFound();
        }
        $to = "/admin/ordini/$id";
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = $this->in('action');
            if ($action === 'paid') {
                $ok = Orders::markPaid($o, (int) $o['total'], $o['currency'], (string) ($o['payment_ref'] ?: 'conferma manuale'));
                Audit::log('order.paid', $o['number']);
                return $this->back($to, $ok ? 'Pagamento registrato.' : 'L’ordine non è in attesa di pagamento.', $ok ? 'ok' : 'error');
            }
            if ($action === 'status') {
                $status = $this->in('status');
                if (!isset(Orders::STATUSES[$status]) || $status === $o['status']) {
                    return $this->back($to, 'Scegli uno stato diverso da quello attuale.', 'error');
                }
                Orders::setStatus($id, $status);
                Audit::log('order.status', $o['number'] . ' ' . $o['status'] . ' → ' . $status);
                return $this->back($to, 'Stato aggiornato: ' . Orders::STATUSES[$status] . '.');
            }
            if ($action === 'ship') {
                $carrier = mb_substr(strip_tags($this->in('carrier')), 0, 100);
                $number = mb_substr((string) preg_replace('/[^A-Za-z0-9\-\/ .]/', '', $this->in('number')), 0, 100);
                $link = $this->in('url');
                if ($link === '' && isset(Orders::CARRIERS[$carrier]) && $number !== '') {
                    $link = str_replace('{n}', rawurlencode($number), Orders::CARRIERS[$carrier]);
                }
                if ($carrier === '' || $number === '' || ($link !== '' && !preg_match('#^https?://[^\s"<>]+$#', $link))) {
                    return $this->back($to, 'Indica corriere e numero di spedizione (e un link valido, se lo inserisci a mano).', 'error');
                }
                if (!in_array($o['status'], ['processing', 'on-hold', 'shipped'], true)) {
                    return $this->back($to, 'Si spediscono solo ordini pagati o in sospeso.', 'error');
                }
                $set = ['tracking_carrier' => $carrier, 'tracking_number' => $number, 'tracking_url' => mb_substr($link, 0, 500) ?: null, 'shipped_at' => date('Y-m-d H:i:s')];
                if ($o['status'] === 'shipped') { // correzione del tracking: niente nuova email
                    DB::run('UPDATE gf_orders SET tracking_carrier = ?, tracking_number = ?, tracking_url = ?, updated_at = ? WHERE id = ?',
                        [$set['tracking_carrier'], $set['tracking_number'], $set['tracking_url'], date('Y-m-d H:i:s'), $id]);
                } else {
                    Orders::setStatus($id, 'shipped', [], $set);
                }
                Audit::log('order.shipped', $o['number']);
                return $this->back($to, 'Spedizione registrata.');
            }
            return $this->back($to);
        }
        return $this->view('order', ['o' => $o, 'items' => Orders::items($id), 'downloads' => Orders::downloads($id)], 'Ordine ' . $o['number']);
    }
}
