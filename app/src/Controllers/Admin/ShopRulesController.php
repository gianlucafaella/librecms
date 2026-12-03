<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Core\Audit;
use GF\Core\Auth;
use GF\Core\Database as DB;
use GF\Core\Response;
use GF\Core\Crypto;
use GF\Modules\Cart;
use GF\Modules\OrderMail;
use GF\Modules\Payments;
use GF\Modules\Shop;
use GF\Modules\Stripe;
use GF\Repositories\Settings;

/** Modulo shop nel pannello (solo amministratori): zone e tariffe di spedizione, coupon, metodi di pagamento. */
final class ShopRulesController extends Base
{
    private function admin(): bool
    {
        return (Auth::user()['role'] ?? '') === 'admin';
    }

    // --- Spedizioni -------------------------------------------------------------------------------

    public function shipping(): Response
    {
        if (!$this->admin()) {
            return $this->forbidden();
        }
        $to = '/admin/negozio/spedizioni';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = $this->in('action');
            $zone = (int) $this->in('zone_id');
            if ($action === 'zone_delete') {
                DB::run('DELETE FROM gf_shipping_zones WHERE id = ?', [$zone]);
                Audit::log('shipping.zone_delete', "#$zone");
                return $this->back($to, 'Zona eliminata.');
            }
            $name = mb_substr(strip_tags($this->in('name')), 0, 100);
            $countries = self::countries($this->in('countries'));
            if ($name === '' || $countries === '') {
                return $this->back($to, 'Indica nome e paesi della zona (codici come IT, SM oppure * per tutti gli altri).', 'error');
            }
            if ($action === 'zone_add') {
                $id = DB::insert('gf_shipping_zones', ['name' => $name, 'countries' => $countries, 'sort' => (int) DB::value('SELECT COALESCE(MAX(sort), 0) + 1 FROM gf_shipping_zones')]);
                Audit::log('shipping.zone_add', "#$id $name");
                return $this->back($to, 'Zona creata: aggiungi le tariffe.');
            }
            if (!DB::value('SELECT id FROM gf_shipping_zones WHERE id = ?', [$zone])) {
                return $this->back($to, 'Zona inesistente.', 'error');
            }
            DB::run('UPDATE gf_shipping_zones SET name = ?, countries = ?, sort = ? WHERE id = ?', [$name, $countries, (int) $this->in('sort'), $zone]);
            foreach (is_array($_POST['rates'] ?? null) ? $_POST['rates'] : [] as $rid => $r) {
                if (!is_array($r)) {
                    continue;
                }
                if (!empty($r['delete'])) {
                    DB::run('DELETE FROM gf_shipping_rates WHERE id = ? AND zone_id = ?', [(int) $rid, $zone]);
                } elseif ($row = self::rate($r)) {
                    DB::run('UPDATE gf_shipping_rates SET type = ?, name = ?, cost = ?, min_total = ?, sort = ? WHERE id = ? AND zone_id = ?', [...array_values($row), (int) $rid, $zone]);
                }
            }
            if (is_array($_POST['new'] ?? null) && trim((string) ($_POST['new']['name'] ?? '')) !== '' && ($row = self::rate($_POST['new']))) {
                DB::insert('gf_shipping_rates', ['zone_id' => $zone] + $row);
            }
            Audit::log('shipping.zone_save', "#$zone $name");
            return $this->back($to, 'Zona salvata.');
        }
        $zones = DB::all('SELECT * FROM gf_shipping_zones ORDER BY sort, id');
        foreach ($zones as &$z) {
            $z['rates'] = DB::all('SELECT * FROM gf_shipping_rates WHERE zone_id = ? ORDER BY sort, id', [$z['id']]);
        }
        unset($z);
        return $this->view('shop-shipping', ['zones' => $zones], 'Spedizioni');
    }

    /** «it, sm  va» → «IT,SM,VA»; solo codici noti o «*». */
    private static function countries(string $in): string
    {
        $codes = array_filter(preg_split('/[\s,;]+/', strtoupper($in)) ?: [], fn ($c) => $c === '*' || isset(Cart::COUNTRIES[$c]));
        return implode(',', array_values(array_unique($codes)));
    }

    private static function rate(array $r): ?array
    {
        $type = (string) ($r['type'] ?? '');
        $name = mb_substr(trim(strip_tags((string) ($r['name'] ?? ''))), 0, 100);
        if (!isset(Cart::RATE_TYPES[$type]) || $name === '') {
            return null;
        }
        $min = trim((string) ($r['min_total'] ?? ''));
        return ['type' => $type, 'name' => $name, 'cost' => $type === 'flat' ? (int) Shop::cents((string) ($r['cost'] ?? '')) : 0,
            'min_total' => $type === 'free' && $min !== '' ? Shop::cents($min) : null, 'sort' => (int) ($r['sort'] ?? 0)];
    }

    // --- Coupon -----------------------------------------------------------------------------------

    // --- Pagamenti ---------------------------------------------------------------------------------

    /** Bonifico, Stripe (chiavi condivise con le donazioni, webhook proprio del negozio), PayPal. Campi segreti vuoti = invariati. */
    public function payments(): Response
    {
        if (!$this->admin()) {
            return $this->forbidden();
        }
        $to = '/admin/negozio/pagamenti';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $iban = strtoupper((string) preg_replace('/\s+/', '', $this->in('bank_iban')));
            $bic = strtoupper((string) preg_replace('/\s+/', '', $this->in('bank_bic')));
            $smode = $this->in('stripe_mode') === 'live' ? 'live' : 'test';
            $pmode = $this->in('paypal_mode') === 'live' ? 'live' : 'sandbox';
            [$sk, $wh, $pid, $psec, $pwh] = [$this->in('stripe_sk'), $this->in('stripe_whsec'), $this->in('paypal_client'), $this->in('paypal_secret'), $this->in('paypal_webhook')];
            $error = match (true) {
                $iban !== '' && !preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban) => 'IBAN non valido.',
                $bic !== '' && !preg_match('/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/', $bic) => 'BIC/SWIFT non valido.',
                $sk !== '' && !Stripe::validKey('sk', $smode, $sk) => "Chiave segreta Stripe non valida per la modalità scelta (sk_{$smode}_… o rk_{$smode}_…).",
                $wh !== '' && !Stripe::validKey('whsec', $smode, $wh) => 'Segreto del webhook Stripe non valido (whsec_…).',
                $pid !== '' && !preg_match('/^[A-Za-z0-9_-]{20,128}$/', $pid) => 'Client ID PayPal non valido.',
                $psec !== '' && !preg_match('/^[A-Za-z0-9_-]{20,128}$/', $psec) => 'Secret PayPal non valido.',
                $pwh !== '' && !preg_match('/^[A-Z0-9]{8,40}$/', $pwh) => 'ID del webhook PayPal non valido.',
                default => null,
            };
            if ($error) {
                return $this->back($to, $error, 'error');
            }
            foreach (array_keys(Payments::METHODS) as $m) {
                Settings::set("shop_pay_$m", isset($_POST["pay_$m"]) ? '1' : '0');
            }
            Settings::set('shop_bank_iban', $iban);
            Settings::set('shop_bank_bic', $bic);
            foreach (['holder' => 120, 'name' => 120, 'note' => 500] as $k => $max) {
                Settings::set("shop_bank_$k", mb_substr(strip_tags($this->in("bank_$k")), 0, $max));
            }
            Settings::set('stripe_mode', $smode);
            if ($sk !== '') {
                Stripe::saveSecret('sk', $smode, $sk);
            }
            if ($wh !== '') {
                Stripe::saveSecret('shopwhsec', $smode, $wh);
            }
            Settings::set('paypal_mode', $pmode);
            if ($pid !== '') {
                Settings::set("paypal_client_$pmode", $pid);
            }
            if ($psec !== '') {
                Settings::set("paypal_secret_$pmode", Crypto::encrypt($psec));
            }
            if ($pwh !== '') {
                Settings::set("paypal_webhook_$pmode", $pwh);
            }
            Audit::log('shop.payments', implode(',', array_keys(Payments::methods())));
            $missing = array_filter(array_keys(Payments::METHODS), fn ($m) => Settings::get("shop_pay_$m") === '1' && !Payments::ready($m));
            return $missing
                ? $this->back($to, 'Salvato, ma non ancora attivo per mancanza di dati: ' . implode(', ', array_map(fn ($m) => Payments::METHODS[$m], $missing)) . '.', 'error')
                : $this->back($to, 'Pagamenti salvati.');
        }
        return $this->view('shop-payments', ['s' => Settings::all(), 'smode' => Stripe::mode(), 'pmode' => Payments::paypalMode()], 'Pagamenti');
    }

    // --- Email degli ordini --------------------------------------------------------------------------

    /** Modelli delle email (oggetto e testo vuoti = predefiniti) e attivazione per stato. */
    public function mails(): Response
    {
        if (!$this->admin()) {
            return $this->forbidden();
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $mail = is_array($_POST['mail'] ?? null) ? $_POST['mail'] : [];
            foreach (array_keys(OrderMail::TEMPLATES) as $k) {
                $m = is_array($mail[$k] ?? null) ? $mail[$k] : [];
                [$defSubject, $defBody] = [OrderMail::TEMPLATES[$k][1], OrderMail::TEMPLATES[$k][2]];
                $subject = mb_substr(trim(str_replace(["\r", "\n"], ' ', strip_tags((string) ($m['subject'] ?? '')))), 0, 190);
                $body = mb_substr(str_replace("\r\n", "\n", trim(strip_tags((string) ($m['body'] ?? '')))), 0, 5000);
                Settings::set("shop_mail_{$k}_subject", $subject === $defSubject ? '' : $subject);
                Settings::set("shop_mail_{$k}_body", $body === $defBody ? '' : $body);
                Settings::set("shop_mail_{$k}_off", empty($m['on']) ? '1' : '');
            }
            Audit::log('shop.mails', '');
            return $this->back('/admin/negozio/email', 'Modelli salvati.');
        }
        return $this->view('shop-mails', [], 'Email degli ordini');
    }

    public function coupons(): Response
    {
        if (!$this->admin()) {
            return $this->forbidden();
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $code = self::code($this->in('code'));
            if ($code === '' || DB::value('SELECT id FROM gf_coupons WHERE code = ?', [$code])) {
                return $this->back('/admin/coupon', 'Codice mancante o già esistente (lettere, numeri, - e _).', 'error');
            }
            $id = DB::insert('gf_coupons', ['code' => $code, 'type' => 'percent', 'amount' => 10, 'active' => 0, 'created_at' => date('Y-m-d H:i:s')]);
            Audit::log('coupon.create', "#$id $code");
            return $this->back("/admin/coupon/$id", 'Coupon creato (non attivo): completa e attiva.');
        }
        $rows = DB::all("SELECT c.*, (SELECT COUNT(*) FROM gf_orders o WHERE o.coupon_code = c.code AND o.status NOT IN ('cancelled', 'failed')) AS uses FROM gf_coupons c ORDER BY c.created_at DESC");
        return $this->view('coupons', ['rows' => $rows], 'Coupon');
    }

    public function coupon(int $id): Response
    {
        if (!$this->admin()) {
            return $this->forbidden();
        }
        $c = DB::one('SELECT * FROM gf_coupons WHERE id = ?', [$id]);
        if (!$c) {
            return (new DashboardController())->notFound();
        }
        $to = "/admin/coupon/$id";
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if ($this->in('action') === 'delete') {
                DB::run('DELETE FROM gf_coupons WHERE id = ?', [$id]);
                Audit::log('coupon.delete', "#$id {$c['code']}");
                return $this->back('/admin/coupon', 'Coupon eliminato.');
            }
            $code = self::code($this->in('code'));
            $type = $this->in('type');
            $date = fn (string $k, string $time) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->in($k)) ? $this->in($k) . ' ' . $time : null;
            $limit = fn (string $k) => $this->in($k) === '' ? null : max(1, (int) $this->in($k));
            $amount = $type === 'percent' ? max(1, min(100, (int) $this->in('amount'))) : ($type === 'fixed' ? (int) Shop::cents($this->in('amount')) : 0);
            if ($code === '' || DB::value('SELECT id FROM gf_coupons WHERE code = ? AND id <> ?', [$code, $id]) || !isset(Cart::COUPON_TYPES[$type])) {
                return $this->back($to, 'Codice mancante o già usato, oppure tipo non valido.', 'error');
            }
            if ($type === 'fixed' && $amount < 1) {
                return $this->back($to, 'Indica l’importo dello sconto (es. 5,00).', 'error');
            }
            DB::run('UPDATE gf_coupons SET code = ?, type = ?, amount = ?, min_total = ?, starts_at = ?, expires_at = ?, usage_limit = ?, per_email_limit = ?, active = ? WHERE id = ?', [
                $code, $type, $amount, $this->in('min_total') === '' ? null : Shop::cents($this->in('min_total')), $date('starts_at', '00:00:00'), $date('expires_at', '23:59:59'),
                $limit('usage_limit'), $limit('per_email_limit'), isset($_POST['active']) ? 1 : 0, $id]);
            Audit::log('coupon.update', "#$id $code");
            return $this->back($to, 'Salvato.');
        }
        return $this->view('coupon-form', ['c' => $c], 'Coupon ' . $c['code']);
    }

    private static function code(string $in): string
    {
        $code = mb_strtoupper(trim($in));
        return preg_match('/^[A-Z0-9_-]{2,50}$/', $code) ? $code : '';
    }
}
