<?php
declare(strict_types=1);

/**
 * Finto server dell'API Stripe per i test (solo locale, nessun pagamento reale).
 * Uso: php -S 127.0.0.1:8093 tests/stripe-mock.php — il CMS lo usa con GF_STRIPE_API=http://127.0.0.1:8093
 * Ogni richiesta è registrata in <tmp>/gf-stripe-mock.log (una riga JSON) per le verifiche dei test.
 */
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];
$key = (string) ($_SERVER['PHP_AUTH_USER'] ?? '');
parse_str((string) file_get_contents('php://input'), $params);
file_put_contents(sys_get_temp_dir() . '/gf-stripe-mock.log', json_encode(['m' => $method, 'p' => $path, 'key' => $key, 'params' => $params,
    'idem' => $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? null]) . "\n", FILE_APPEND | LOCK_EX);
header('Content-Type: application/json');
$live = str_contains($key, '_live_');
if (!preg_match('/^(sk|rk)_(test|live)_/', $key)) {
    http_response_code(401);
    exit(json_encode(['error' => ['message' => 'Invalid API Key provided']]));
}
$id = fn (string $p) => $p . '_' . ($live ? 'live' : 'test') . '_' . bin2hex(random_bytes(8));
// Sessioni create, rilette da GET /v1/checkout/sessions/{id}: i test segnano una sessione pagata scrivendo in questo file.
$store = sys_get_temp_dir() . '/gf-stripe-mock-sessions.json';
$sessions = is_file($store) ? (json_decode((string) file_get_contents($store), true) ?: []) : [];
if ($method === 'GET' && preg_match('#^/v1/checkout/sessions/(cs_\w+)$#', $path, $m)) {
    $s = $sessions[$m[1]] ?? null;
    http_response_code($s ? 200 : 404);
    exit(json_encode($s ?? ['error' => ['message' => 'No such checkout.session']]));
}
$out = match ("$method $path") {
    'POST /v1/checkout/sessions' => (function () use ($id, $live, $params, $store, $sessions) {
        $sid = $id('cs');
        $s = ['id' => $sid, 'object' => 'checkout.session', 'livemode' => $live, 'url' => 'https://checkout.stripe.com/c/pay/' . $sid,
            'client_reference_id' => $params['client_reference_id'] ?? null, 'amount_total' => (int) ($params['line_items'][0]['price_data']['unit_amount'] ?? 0),
            'currency' => $params['line_items'][0]['price_data']['currency'] ?? 'eur', 'payment_status' => 'unpaid', 'payment_intent' => null];
        $sessions[$sid] = $s;
        file_put_contents($store, json_encode($sessions), LOCK_EX);
        return $s;
    })(),
    'GET /v1/balance' => ['object' => 'balance', 'livemode' => $live],
    'POST /v1/refunds' => ['id' => $id('re'), 'object' => 'refund', 'status' => 'succeeded', 'payment_intent' => $params['payment_intent'] ?? null],
    'POST /v1/webhook_endpoints' => ['id' => $id('we'), 'object' => 'webhook_endpoint', 'secret' => 'whsec_' . bin2hex(random_bytes(16)), 'url' => $params['url'] ?? ''],
    default => null,
};
if ($out === null) {
    http_response_code(404);
    $out = ['error' => ['message' => "Unrecognized request URL ($method $path)"]];
}
echo json_encode($out);
