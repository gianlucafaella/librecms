<?php
declare(strict_types=1);

namespace GF\Modules;

use GF\Core\Crypto;
use GF\Core\Database as DB;
use GF\Repositories\Settings;

/**
 * Modulo shop, pagamenti: bonifico (conferma manuale), Stripe Checkout e PayPal (Orders v2), via REST senza SDK.
 * Il cliente paga sulle pagine di Stripe/PayPal: nessun dato di carta passa dal server. Un ordine risulta pagato solo
 * con una conferma letta dal gateway (webhook verificato, sessione Stripe, cattura PayPal) e con l'importo esatto.
 * Stripe usa le chiavi del modulo donazioni (stesso account, impostazioni stripe_sk_*) e un segreto webhook proprio.
 */
final class Payments
{
    public const METHODS = ['bank' => 'Bonifico bancario', 'stripe' => 'Carta di pagamento (Stripe)', 'paypal' => 'PayPal'];
    public const STRIPE_EVENTS = ['checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.async_payment_failed', 'checkout.session.expired'];
    public const PAYPAL_EVENTS = ['CHECKOUT.ORDER.APPROVED', 'PAYMENT.CAPTURE.COMPLETED', 'PAYMENT.CAPTURE.DENIED'];

    /** Metodi attivi e configurati (codice => nome). */
    public static function methods(): array
    {
        return array_filter(self::METHODS, fn ($m) => Settings::get("shop_pay_$m") === '1' && self::ready($m), ARRAY_FILTER_USE_KEY);
    }

    public static function ready(string $m): bool
    {
        $pm = self::paypalMode();
        return match ($m) {
            'bank' => Settings::get('shop_bank_iban') !== '',
            'stripe' => Stripe::secret('sk') !== '' && Stripe::secret('shopwhsec') !== '',
            'paypal' => Settings::get("paypal_client_$pm") !== '' && self::paypalSecret($pm) !== '' && Settings::get("paypal_webhook_$pm") !== '',
            default => false,
        };
    }

    /**
     * Avvia il pagamento di un ordine in attesa: URL esterno dove mandare il cliente, '' se non serve
     * (bonifico, totale zero) oppure null se il gateway non ha risposto come previsto.
     */
    public static function start(array $o): ?string
    {
        if ((int) $o['total'] <= 0) {
            Orders::markPaid($o, 0, $o['currency'], 'gratuito');
            return '';
        }
        if ($o['payment_method'] === 'bank') { // merce impegnata in attesa del bonifico, confermato a mano nel pannello
            Orders::setStatus((int) $o['id'], 'on-hold', ['pending']);
            return '';
        }
        return match ($o['payment_method']) {
            'stripe' => self::stripeStart($o),
            'paypal' => self::paypalStart($o),
            default => null,
        };
    }

    /** Evento webhook già visto? Lo registra e restituisce true solo la prima volta. */
    private static function once(string $provider, string $id, string $type): bool
    {
        return $id !== '' && DB::run('INSERT IGNORE INTO gf_payment_events (provider, event_id, type, received_at) VALUES (?, ?, ?, ?)',
            [$provider, mb_substr($id, 0, 100), mb_substr($type, 0, 100), date('Y-m-d H:i:s')]) > 0;
    }

    private static function setRef(array $o, string $ref): void
    {
        DB::run('UPDATE gf_orders SET payment_ref = ?, updated_at = ? WHERE id = ?', [$ref, date('Y-m-d H:i:s'), $o['id']]);
    }

    // --- Stripe -----------------------------------------------------------------------------------

    private static function stripeStart(array $o): ?string
    {
        $back = url('/ordine/' . $o['token'] . '/');
        [$code, $s] = Stripe::api('POST', '/v1/checkout/sessions', [
            'mode' => 'payment', 'client_reference_id' => (string) $o['id'], 'customer_email' => $o['email'], 'locale' => 'it',
            'line_items[0][quantity]' => 1,
            'line_items[0][price_data][currency]' => strtolower($o['currency']),
            'line_items[0][price_data][unit_amount]' => (int) $o['total'],
            'line_items[0][price_data][product_data][name]' => 'Ordine ' . $o['number'] . ' — ' . Settings::get('site_name'),
            'metadata[order]' => $o['number'],
            'success_url' => $back . '?pagamento=ok', 'cancel_url' => $back,
        ]);
        $pay = (string) ($s['url'] ?? '');
        if ($code !== 200 || !isset($s['id']) || !str_starts_with($pay, 'https://checkout.stripe.com/')) {
            return null;
        }
        self::setRef($o, (string) $s['id']);
        return $pay;
    }

    /** Al ritorno del cliente: legge la sessione da Stripe senza aspettare il webhook. */
    public static function stripeSync(array $o): void
    {
        if ($o['status'] === 'pending' && $o['payment_method'] === 'stripe' && str_starts_with((string) $o['payment_ref'], 'cs_')) {
            [$code, $s] = Stripe::api('GET', '/v1/checkout/sessions/' . rawurlencode((string) $o['payment_ref']));
            if ($code === 200) {
                self::stripeSession($s, 'checkout.session.completed');
            }
        }
    }

    /** Sessione Checkout → stato dell'ordine (solo la sessione dell'ultimo tentativo di pagamento). */
    private static function stripeSession(array $s, string $type): void
    {
        $o = DB::one("SELECT * FROM gf_orders WHERE id = ? AND payment_method = 'stripe'", [(int) ($s['client_reference_id'] ?? 0)]);
        if (!$o || $o['payment_ref'] !== ($s['id'] ?? null)) {
            return;
        }
        match (true) {
            $type === 'checkout.session.expired' => Orders::setStatus((int) $o['id'], 'cancelled', ['pending']),
            $type === 'checkout.session.async_payment_failed' => Orders::setStatus((int) $o['id'], 'failed', ['pending']),
            ($s['payment_status'] ?? '') === 'paid' => Orders::markPaid($o, (int) ($s['amount_total'] ?? -1), (string) ($s['currency'] ?? ''), (string) ($s['payment_intent'] ?? $s['id'])),
            default => null, // pagamento differito (es. SEPA): arriverà async_payment_*
        };
    }

    /** Webhook Stripe del negozio: codice HTTP da restituire. */
    public static function stripeWebhook(string $payload, string $signature): int
    {
        if (!Stripe::verifySignature($payload, $signature, Stripe::secret('shopwhsec'))) {
            return 400;
        }
        $e = json_decode($payload, true);
        $type = (string) ($e['type'] ?? '');
        if (is_array($e) && in_array($type, self::STRIPE_EVENTS, true) && self::once('stripe', (string) ($e['id'] ?? ''), $type)) {
            self::stripeSession((array) ($e['data']['object'] ?? []), $type);
        }
        return 200;
    }

    // --- PayPal -----------------------------------------------------------------------------------

    public static function paypalMode(): string
    {
        return Settings::get('paypal_mode') === 'live' ? 'live' : 'sandbox';
    }

    public static function paypalSecret(string $mode): string
    {
        $enc = Settings::get("paypal_secret_$mode");
        try {
            return $enc !== '' ? Crypto::decrypt($enc) : '';
        } catch (\Throwable) {
            return '';
        }
    }

    /** Richiesta HTTP all'API PayPal. In test GF_PAYPAL_API può puntare a un finto server locale (solo localhost). */
    private static function paypalHttp(string $method, string $path, array $headers, string $body, ?string $userpwd = null): array
    {
        $base = self::paypalMode() === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
        $override = (string) getenv('GF_PAYPAL_API');
        $local = $override !== '' && preg_match('#^http://(127\.0\.0\.1|localhost):\d+$#', $override);
        $ch = curl_init(($local ? $override : $base) . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_HTTPHEADER => $headers, CURLOPT_POSTFIELDS => $body, CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | ($local ? CURLPROTO_HTTP : 0),
        ]);
        if ($userpwd !== null) {
            curl_setopt($ch, CURLOPT_USERPWD, $userpwd);
        }
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $json = is_string($raw) ? json_decode($raw, true) : null;
        return [$code, is_array($json) ? $json : []];
    }

    /** Chiamata autenticata (token OAuth client credentials). Restituisce [codice HTTP, JSON]. */
    public static function paypalApi(string $method, string $path, array|object $body): array
    {
        $mode = self::paypalMode();
        [$c, $tok] = self::paypalHttp('POST', '/v1/oauth2/token', ['Content-Type: application/x-www-form-urlencoded'], 'grant_type=client_credentials',
            Settings::get("paypal_client_$mode") . ':' . self::paypalSecret($mode));
        if ($c !== 200 || empty($tok['access_token'])) {
            return [$c, $tok];
        }
        return self::paypalHttp($method, $path, ['Content-Type: application/json', 'Authorization: Bearer ' . $tok['access_token'],
            'PayPal-Request-Id: ' . bin2hex(random_bytes(16))], (string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private static function paypalStart(array $o): ?string
    {
        $back = url('/ordine/' . $o['token'] . '/');
        [$code, $r] = self::paypalApi('POST', '/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [['reference_id' => $o['number'], 'custom_id' => (string) $o['id'], 'description' => 'Ordine ' . $o['number'],
                'amount' => ['currency_code' => $o['currency'], 'value' => number_format((int) $o['total'] / 100, 2, '.', '')]]],
            'payment_source' => ['paypal' => ['experience_context' => ['return_url' => $back . 'paypal/', 'cancel_url' => $back, 'user_action' => 'PAY_NOW',
                'shipping_preference' => 'NO_SHIPPING', 'locale' => 'it-IT', 'brand_name' => mb_substr(Settings::get('site_name'), 0, 127)]]],
        ]);
        $pay = '';
        foreach ((array) ($r['links'] ?? []) as $l) {
            if (in_array($l['rel'] ?? '', ['payer-action', 'approve'], true)) {
                $pay = (string) ($l['href'] ?? '');
            }
        }
        if (!in_array($code, [200, 201], true) || empty($r['id']) || !preg_match('#^https://www\.(sandbox\.)?paypal\.com/#', $pay)) {
            return null;
        }
        self::setRef($o, (string) $r['id']);
        return $pay;
    }

    /** Cattura dell'ordine PayPal approvato dal cliente (ritorno sul sito o webhook CHECKOUT.ORDER.APPROVED). */
    public static function paypalCapture(array $o): void
    {
        if ($o['status'] !== 'pending' || $o['payment_method'] !== 'paypal' || (string) $o['payment_ref'] === '') {
            return;
        }
        [$code, $r] = self::paypalApi('POST', '/v2/checkout/orders/' . rawurlencode((string) $o['payment_ref']) . '/capture', new \stdClass());
        $cap = $r['purchase_units'][0]['payments']['captures'][0] ?? [];
        if (in_array($code, [200, 201], true) && ($cap['status'] ?? '') === 'COMPLETED') {
            Orders::markPaid($o, self::cents($cap['amount']['value'] ?? ''), (string) ($cap['amount']['currency_code'] ?? ''), (string) ($cap['id'] ?? ''));
        }
    }

    private static function cents(mixed $value): int
    {
        return is_string($value) && preg_match('/^\d+(\.\d{1,2})?$/', $value) ? (int) round((float) $value * 100) : -1;
    }

    /** Webhook PayPal: firma verificata dall'API PayPal (verify-webhook-signature) con l'ID del webhook configurato. */
    public static function paypalWebhook(string $payload, array $server): int
    {
        $e = json_decode($payload, true);
        $wid = Settings::get('paypal_webhook_' . self::paypalMode());
        if (!is_array($e) || $wid === '') {
            return 400;
        }
        $h = fn (string $k) => (string) ($server['HTTP_PAYPAL_' . $k] ?? '');
        [$c, $v] = self::paypalApi('POST', '/v1/notifications/verify-webhook-signature', ['auth_algo' => $h('AUTH_ALGO'), 'cert_url' => $h('CERT_URL'),
            'transmission_id' => $h('TRANSMISSION_ID'), 'transmission_sig' => $h('TRANSMISSION_SIG'), 'transmission_time' => $h('TRANSMISSION_TIME'),
            'webhook_id' => $wid, 'webhook_event' => $e]);
        if ($c !== 200 || ($v['verification_status'] ?? '') !== 'SUCCESS') {
            return 400;
        }
        $type = (string) ($e['event_type'] ?? '');
        if (!in_array($type, self::PAYPAL_EVENTS, true) || !self::once('paypal', (string) ($e['id'] ?? ''), $type)) {
            return 200;
        }
        $r = (array) ($e['resource'] ?? []);
        $oid = (int) ($type === 'CHECKOUT.ORDER.APPROVED' ? ($r['purchase_units'][0]['custom_id'] ?? 0) : ($r['custom_id'] ?? 0));
        $o = DB::one("SELECT * FROM gf_orders WHERE id = ? AND payment_method = 'paypal'", [$oid]);
        if (!$o) {
            return 200;
        }
        match ($type) {
            'CHECKOUT.ORDER.APPROVED' => ($r['id'] ?? null) === $o['payment_ref'] ? self::paypalCapture($o) : null,
            'PAYMENT.CAPTURE.COMPLETED' => Orders::markPaid($o, self::cents($r['amount']['value'] ?? ''), (string) ($r['amount']['currency_code'] ?? ''), (string) ($r['id'] ?? '')),
            'PAYMENT.CAPTURE.DENIED' => Orders::setStatus((int) $o['id'], 'failed', ['pending', 'on-hold']),
        };
        return 200;
    }
}
