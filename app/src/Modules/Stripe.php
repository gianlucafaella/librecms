<?php
declare(strict_types=1);

namespace GF\Modules;

use GF\Core\Crypto;
use GF\Core\Database as DB;
use GF\Repositories\Settings;

/**
 * Modulo stripe: donazioni con Stripe Checkout tramite API REST (cURL, nessun SDK).
 * Il visitatore paga sulla pagina ospitata da Stripe: nessun dato di carta passa dal server.
 * Chiavi segrete e segreto del webhook cifrati nelle impostazioni, separati per modalità test/live.
 */
final class Stripe
{
    public const EVENTS = ['checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.async_payment_failed',
        'checkout.session.expired', 'charge.refunded', 'invoice.paid'];
    public const MIN_CENTS = 100;
    public const MAX_CENTS = 1_000_000;
    private const TOLERANCE = 300;

    public static function mode(): string
    {
        return Settings::get('stripe_mode') === 'live' ? 'live' : 'test';
    }

    /** Segreto cifrato (sk o whsec) della modalità indicata, oppure ''. */
    public static function secret(string $kind, ?string $mode = null): string
    {
        $enc = Settings::get("stripe_{$kind}_" . ($mode ?? self::mode()));
        try {
            return $enc !== '' ? Crypto::decrypt($enc) : '';
        } catch (\Throwable) {
            return '';
        }
    }

    public static function saveSecret(string $kind, string $mode, string $value): void
    {
        Settings::set("stripe_{$kind}_$mode", $value === '' ? '' : Crypto::encrypt($value));
    }

    /** Chiave mostrata nel pannello: solo prefisso e ultime 4 cifre. */
    public static function masked(string $kind, string $mode): string
    {
        $s = self::secret($kind, $mode);
        return $s === '' ? '' : substr($s, 0, strpos($s, '_', 4) ?: 7) . '_…' . substr($s, -4);
    }

    public static function validKey(string $kind, string $mode, string $v): bool
    {
        return $kind === 'sk'
            ? (bool) preg_match('/^(sk|rk)_' . $mode . '_[A-Za-z0-9]{16,}$/', $v)
            : (bool) preg_match('#^whsec_[A-Za-z0-9+/=]{16,}$#', $v);
    }

    public static function ready(): bool
    {
        return self::secret('sk') !== '' && self::secret('whsec') !== '';
    }

    /** Importi suggeriti in euro (impostazione "5,10,25,50"). */
    public static function amounts(): array
    {
        $list = array_filter(array_map('intval', explode(',', Settings::get('stripe_amounts', '5,10,25,50'))), fn ($v) => $v * 100 >= self::MIN_CENTS && $v * 100 <= self::MAX_CENTS);
        return array_values(array_unique($list)) ?: [5, 10, 25, 50];
    }

    public static function recurringEnabled(): bool
    {
        return Settings::get('stripe_recurring') === '1';
    }

    /**
     * Chiamata all'API Stripe (form-encoded). Restituisce [codice HTTP, JSON decodificato].
     * In sviluppo/test GF_STRIPE_API può puntare a un finto server locale (solo localhost).
     */
    public static function api(string $method, string $path, array $params = [], ?string $key = null): array
    {
        $base = 'https://api.stripe.com';
        $override = (string) getenv('GF_STRIPE_API');
        if ($override !== '' && preg_match('#^http://(127\.0\.0\.1|localhost):\d+$#', $override)) {
            $base = $override;
        }
        $ch = curl_init($base . $path . ($method === 'GET' && $params ? '?' . http_build_query($params) : ''));
        $headers = ['Stripe-Version: 2024-06-20'];
        if ($method === 'POST') {
            $headers[] = 'Idempotency-Key: ' . bin2hex(random_bytes(16));
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_USERPWD => ($key ?? self::secret('sk')) . ':', CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | ($base === 'https://api.stripe.com' ? 0 : CURLPROTO_HTTP),
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
        }
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $json = is_string($raw) ? json_decode($raw, true) : null;
        return [$code, is_array($json) ? $json : []];
    }

    /** Crea la Checkout Session e registra la donazione in attesa. Restituisce l'URL di pagamento o null. */
    public static function checkout(int $cents, bool $monthly, bool $public): ?string
    {
        $name = 'Donazione a ' . Settings::get('site_name');
        $p = [
            'mode' => $monthly ? 'subscription' : 'payment',
            'line_items[0][quantity]' => 1,
            'line_items[0][price_data][currency]' => 'eur',
            'line_items[0][price_data][unit_amount]' => $cents,
            'line_items[0][price_data][product_data][name]' => $monthly ? $name . ' (mensile)' : $name,
            'success_url' => url('/conferma-donazione/') . '?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => url('/donazione-fallita/'),
            'locale' => 'it',
            'metadata[public]' => $public ? '1' : '0',
        ];
        if ($monthly) {
            $p['line_items[0][price_data][recurring][interval]'] = 'month';
        } else {
            $p['submit_type'] = 'donate';
        }
        if ($public) { // nome da mostrare tra i sostenitori, chiesto da Stripe solo con il consenso
            $p += ['custom_fields[0][key]' => 'nome_pubblico', 'custom_fields[0][type]' => 'text', 'custom_fields[0][optional]' => 'true',
                'custom_fields[0][label][type]' => 'custom', 'custom_fields[0][label][custom]' => 'Nome da mostrare tra i sostenitori'];
        }
        [$code, $s] = self::api('POST', '/v1/checkout/sessions', $p);
        $url = (string) ($s['url'] ?? '');
        if ($code !== 200 || !isset($s['id']) || !str_starts_with($url, 'https://checkout.stripe.com/')) {
            return null;
        }
        DB::insert('gf_donations', ['session_id' => $s['id'], 'amount' => $cents, 'currency' => 'eur', 'recurring' => $monthly ? 1 : 0,
            'livemode' => !empty($s['livemode']) ? 1 : 0, 'status' => 'pending', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
        return $url;
    }

    /** Verifica la firma Stripe-Signature (HMAC-SHA256 di "t.payload") con tolleranza temporale. */
    public static function verifySignature(string $payload, string $header, string $secret, ?int $now = null): bool
    {
        if ($secret === '' || !preg_match('/(?:^|,)\s*t=(\d+)/', $header, $t)) {
            return false;
        }
        if (abs(($now ?? time()) - (int) $t[1]) > self::TOLERANCE) {
            return false;
        }
        $expected = hash_hmac('sha256', $t[1] . '.' . $payload, $secret);
        preg_match_all('/(?:^|,)\s*v1=([a-f0-9]{64})/', $header, $sigs);
        foreach ($sigs[1] as $sig) {
            if (hash_equals($expected, $sig)) {
                return true;
            }
        }
        return false;
    }

    /** Applica un evento verificato. Restituisce false se già elaborato (idempotenza). */
    public static function handle(array $event): bool
    {
        $id = (string) ($event['id'] ?? '');
        $type = (string) ($event['type'] ?? '');
        if ($id === '' || DB::value('SELECT 1 FROM gf_stripe_events WHERE event_id = ?', [$id])) {
            return false;
        }
        DB::insert('gf_stripe_events', ['event_id' => $id, 'type' => mb_substr($type, 0, 100), 'received_at' => date('Y-m-d H:i:s')]);
        $o = (array) ($event['data']['object'] ?? []);
        $now = date('Y-m-d H:i:s');
        switch ($type) {
            case 'checkout.session.completed':
            case 'checkout.session.async_payment_succeeded':
            case 'checkout.session.async_payment_failed':
            case 'checkout.session.expired':
                $status = match (true) {
                    $type === 'checkout.session.expired' => 'expired',
                    $type === 'checkout.session.async_payment_failed' => 'failed',
                    ($o['payment_status'] ?? '') === 'paid' => 'paid',
                    default => 'pending', // pagamento differito (es. bonifico SEPA): arriverà async_payment_*
                };
                $name = null;
                if (($o['metadata']['public'] ?? '') === '1') {
                    foreach ((array) ($o['custom_fields'] ?? []) as $f) {
                        if (($f['key'] ?? '') === 'nome_pubblico' && trim((string) ($f['text']['value'] ?? '')) !== '') {
                            $name = mb_substr(trim(strip_tags((string) $f['text']['value'])), 0, 120);
                        }
                    }
                }
                $row = ['payment_intent' => $o['payment_intent'] ?? null, 'subscription_id' => $o['subscription'] ?? null, 'status' => $status, 'updated_at' => $now];
                if (isset($o['amount_total'])) {
                    $row['amount'] = (int) $o['amount_total'];
                }
                if ($name !== null) {
                    $row['public_name'] = $name;
                }
                $sid = (string) ($o['id'] ?? '');
                if (DB::value('SELECT id FROM gf_donations WHERE session_id = ?', [$sid])) {
                    $set = implode(', ', array_map(fn ($k) => "$k = ?", array_keys($row)));
                    DB::run("UPDATE gf_donations SET $set WHERE session_id = ?", [...array_values($row), $sid]);
                } elseif ($sid !== '') { // sessione creata altrove (es. dashboard Stripe): registrata comunque
                    DB::insert('gf_donations', $row + ['session_id' => $sid, 'amount' => (int) ($o['amount_total'] ?? 0), 'currency' => substr((string) ($o['currency'] ?? 'eur'), 0, 3),
                        'recurring' => ($o['mode'] ?? '') === 'subscription' ? 1 : 0, 'livemode' => !empty($event['livemode']) ? 1 : 0, 'created_at' => $now]);
                }
                break;
            case 'charge.refunded':
                if (!empty($o['payment_intent']) && !empty($o['refunded'])) {
                    DB::run("UPDATE gf_donations SET status = 'refunded', updated_at = ? WHERE payment_intent = ?", [$now, $o['payment_intent']]);
                }
                break;
            case 'invoice.paid':
                // Rinnovi delle donazioni mensili (la prima rata è già registrata dalla sessione).
                if (($o['billing_reason'] ?? '') === 'subscription_cycle' && !empty($o['id'])) {
                    $first = DB::one('SELECT public_name FROM gf_donations WHERE subscription_id = ? ORDER BY id LIMIT 1', [$o['subscription'] ?? '']);
                    DB::run('INSERT IGNORE INTO gf_donations (invoice_id, subscription_id, payment_intent, amount, currency, recurring, livemode, status, public_name, created_at, updated_at)
                        VALUES (?, ?, ?, ?, ?, 1, ?, \'paid\', ?, ?, ?)', [$o['id'], $o['subscription'] ?? null, $o['payment_intent'] ?? null, (int) ($o['amount_paid'] ?? 0),
                        substr((string) ($o['currency'] ?? 'eur'), 0, 3), !empty($event['livemode']) ? 1 : 0, $first['public_name'] ?? null, $now, $now]);
                }
                break;
        }
        return true;
    }

    /** Crea l'endpoint webhook su Stripe e ne salva il segreto (configurazione via API). */
    public static function createWebhook(string $mode): ?string
    {
        [$code, $w] = self::api('POST', '/v1/webhook_endpoints', ['url' => url('/stripe/webhook'), 'enabled_events' => self::EVENTS,
            'description' => Settings::get('site_name') . ' — donazioni (CMS)'], self::secret('sk', $mode));
        if ($code !== 200 || !self::validKey('whsec', $mode, (string) ($w['secret'] ?? ''))) {
            return $w['error']['message'] ?? 'Creazione non riuscita (HTTP ' . $code . ').';
        }
        self::saveSecret('whsec', $mode, $w['secret']);
        Settings::set("stripe_webhook_id_$mode", (string) ($w['id'] ?? ''));
        return null;
    }
}
