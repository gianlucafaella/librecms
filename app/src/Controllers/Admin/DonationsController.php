<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Core\Audit;
use GF\Core\Auth;
use GF\Core\Database as DB;
use GF\Core\Response;
use GF\Modules\Stripe;
use GF\Repositories\Settings;

/** Modulo stripe: configurazione via API e registro donazioni (solo amministratori). */
final class DonationsController extends Base
{
    private const STATUSES = ['paid' => 'Pagata', 'pending' => 'In attesa', 'failed' => 'Fallita', 'expired' => 'Scaduta', 'refunded' => 'Rimborsata'];

    public function index(): Response
    {
        if (!Auth::isAdmin()) {
            return $this->forbidden();
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if ($r = $this->needsReauth('/admin/donazioni')) {
                return $r; // chiavi e pagamenti: password + 2FA recenti
            }
            return match ($this->in('action')) {
                'settings' => $this->saveSettings(),
                'check' => $this->check(),
                'webhook' => $this->webhook(),
                default => $this->back('/admin/donazioni'),
            };
        }
        $status = is_string($_GET['stato'] ?? null) && isset(self::STATUSES[$_GET['stato']]) ? $_GET['stato'] : '';
        $rows = DB::all('SELECT * FROM gf_donations' . ($status ? ' WHERE status = ?' : '') . ' ORDER BY id DESC LIMIT 300', $status ? [$status] : []);
        $mode = Stripe::mode();
        return $this->view('donations', [
            'rows' => $rows, 'status' => $status, 'statuses' => self::STATUSES, 'mode' => $mode,
            'keys' => ['test' => ['sk' => Stripe::masked('sk', 'test'), 'whsec' => Stripe::masked('whsec', 'test')], 'live' => ['sk' => Stripe::masked('sk', 'live'), 'whsec' => Stripe::masked('whsec', 'live')]],
            'amounts' => implode(', ', Stripe::amounts()), 'recurring' => Stripe::recurringEnabled(),
            'totals' => DB::all("SELECT YEAR(created_at) AS y, COUNT(*) AS n, SUM(amount) AS cents FROM gf_donations WHERE status = 'paid' AND livemode = ? GROUP BY y ORDER BY y DESC LIMIT 5", [$mode === 'live' ? 1 : 0]),
            'webhookUrl' => url('/stripe/webhook'),
        ], 'Donazioni');
    }

    public function refund(int $id): Response
    {
        if (!Auth::isAdmin()) {
            return $this->forbidden();
        }
        if ($r = $this->needsReauth('/admin/donazioni')) {
            return $r;
        }
        $d = DB::one('SELECT * FROM gf_donations WHERE id = ?', [$id]);
        if (!$d || $d['status'] !== 'paid' || !$d['payment_intent']) {
            return $this->back('/admin/donazioni', 'Solo una donazione pagata può essere rimborsata.', 'error');
        }
        if ($this->in('confirm') !== 'RIMBORSA') {
            return $this->back('/admin/donazioni', 'Per confermare il rimborso scrivi RIMBORSA.', 'error');
        }
        [$code, $res] = Stripe::api('POST', '/v1/refunds', ['payment_intent' => $d['payment_intent']], Stripe::secret('sk', $d['livemode'] ? 'live' : 'test'));
        if ($code !== 200) {
            return $this->back('/admin/donazioni', 'Rimborso rifiutato da Stripe: ' . ($res['error']['message'] ?? "HTTP $code"), 'error');
        }
        DB::run("UPDATE gf_donations SET status = 'refunded', updated_at = NOW() WHERE id = ?", [$id]);
        Audit::log('stripe.refund', "#$id " . number_format($d['amount'] / 100, 2, ',', '.') . ' ' . strtoupper($d['currency']));
        return $this->back('/admin/donazioni', 'Rimborso eseguito.');
    }

    private function saveSettings(): Response
    {
        $errors = [];
        foreach (['test', 'live'] as $m) {
            foreach (['sk', 'whsec'] as $k) {
                $v = $this->in("{$k}_$m");
                if (isset($_POST["clear_{$k}_$m"])) {
                    Stripe::saveSecret($k, $m, '');
                } elseif ($v !== '') {
                    Stripe::validKey($k, $m, $v) ? Stripe::saveSecret($k, $m, $v) : $errors[] = ($k === 'sk' ? "Chiave segreta $m" : "Segreto webhook $m") . ' non valido.';
                }
            }
        }
        $mode = $this->in('mode') === 'live' ? 'live' : 'test';
        if ($mode === 'live' && (Stripe::secret('sk', 'live') === '' || Stripe::secret('whsec', 'live') === '')) {
            $errors[] = 'Per attivare la modalità live servono chiave segreta e segreto webhook live.';
            $mode = Stripe::mode();
        }
        Settings::set('stripe_mode', $mode);
        $amounts = array_filter(array_map('intval', explode(',', $this->in('amounts'))), fn ($v) => $v >= 1 && $v <= 10000);
        Settings::set('stripe_amounts', implode(',', array_slice(array_unique($amounts), 0, 6)));
        Settings::set('stripe_recurring', isset($_POST['recurring']) ? '1' : '0');
        Audit::log('stripe.settings', "modalità $mode");
        \GF\Core\Cache::contentChanged();
        return $this->back('/admin/donazioni', $errors ? implode(' ', $errors) : 'Impostazioni salvate.', $errors ? 'error' : 'ok');
    }

    /** Verifica la chiave della modalità attiva chiamando l'API (saldo dell'account). */
    private function check(): Response
    {
        if (Stripe::secret('sk') === '') {
            return $this->back('/admin/donazioni', 'Inserisci prima la chiave segreta.', 'error');
        }
        [$code, $res] = Stripe::api('GET', '/v1/balance');
        $ok = $code === 200 && (bool) ($res['livemode'] ?? false) === (Stripe::mode() === 'live');
        return $this->back('/admin/donazioni', $ok ? 'Connessione a Stripe riuscita (modalità ' . Stripe::mode() . ').' : 'Connessione non riuscita: ' . ($res['error']['message'] ?? "HTTP $code"), $ok ? 'ok' : 'error');
    }

    private function webhook(): Response
    {
        $mode = Stripe::mode();
        if (Stripe::secret('sk', $mode) === '') {
            return $this->back('/admin/donazioni', 'Inserisci prima la chiave segreta.', 'error');
        }
        if (!str_starts_with(url('/'), 'https://')) {
            return $this->back('/admin/donazioni', 'Stripe accetta solo webhook HTTPS: configura il sito con https.', 'error');
        }
        $err = Stripe::createWebhook($mode);
        Audit::log('stripe.webhook', $err ?? "creato ($mode)");
        return $this->back('/admin/donazioni', $err ?? 'Webhook creato su Stripe e segreto salvato.', $err ? 'error' : 'ok');
    }
}
