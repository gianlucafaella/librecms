<?php
declare(strict_types=1);

/**
 * Finto server dell'API PayPal per i test (solo locale, nessun pagamento reale).
 * Uso: php -S 127.0.0.1:8095 tests/paypal-mock.php — il CMS lo usa con GF_PAYPAL_API=http://127.0.0.1:8095
 * Ordini in <tmp>/gf-paypal-mock-orders.json; richieste registrate in <tmp>/gf-paypal-mock.log.
 * Webhook: la firma è «valida» solo se l'header PayPal-Transmission-Sig vale "firma-valida".
 */
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];
$raw = (string) file_get_contents('php://input');
$body = json_decode($raw, true) ?: [];
file_put_contents(sys_get_temp_dir() . '/gf-paypal-mock.log', json_encode(['m' => $method, 'p' => $path, 'body' => $body ?: $raw,
    'auth' => $_SERVER['HTTP_AUTHORIZATION'] ?? ('basic:' . ($_SERVER['PHP_AUTH_USER'] ?? '')), 'rid' => $_SERVER['HTTP_PAYPAL_REQUEST_ID'] ?? null]) . "\n", FILE_APPEND | LOCK_EX);
header('Content-Type: application/json');
$store = sys_get_temp_dir() . '/gf-paypal-mock-orders.json';
$orders = is_file($store) ? (json_decode((string) file_get_contents($store), true) ?: []) : [];
$save = function () use (&$orders, $store) {
    file_put_contents($store, json_encode($orders), LOCK_EX);
};
$fail = function (int $code, string $msg) {
    http_response_code($code);
    exit(json_encode(['name' => $msg, 'message' => $msg]));
};

if ($path === '/v1/oauth2/token') {
    ($_SERVER['PHP_AUTH_USER'] ?? '') !== '' && ($_SERVER['PHP_AUTH_PW'] ?? '') !== '' || $fail(401, 'invalid_client');
    exit(json_encode(['access_token' => 'A21-mock-' . bin2hex(random_bytes(6)), 'token_type' => 'Bearer', 'expires_in' => 32400]));
}
str_starts_with((string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''), 'Bearer A21-mock-') || $fail(401, 'AUTHENTICATION_FAILURE');

if ($method === 'POST' && $path === '/v2/checkout/orders') {
    $id = strtoupper(bin2hex(random_bytes(9)));
    $orders[$id] = ['id' => $id, 'status' => 'PAYER_ACTION_REQUIRED', 'purchase_units' => $body['purchase_units'] ?? []];
    $save();
    exit(json_encode(['id' => $id, 'status' => 'PAYER_ACTION_REQUIRED', 'links' => [
        ['rel' => 'self', 'href' => "https://api-m.sandbox.paypal.com/v2/checkout/orders/$id"],
        ['rel' => 'payer-action', 'href' => "https://www.sandbox.paypal.com/checkoutnow?token=$id"]]]));
}
if ($method === 'POST' && preg_match('#^/v2/checkout/orders/(\w+)/capture$#', $path, $m)) {
    $o = $orders[$m[1]] ?? $fail(404, 'RESOURCE_NOT_FOUND');
    $o['status'] === 'COMPLETED' && $fail(422, 'ORDER_ALREADY_CAPTURED');
    $o['status'] = 'COMPLETED';
    $orders[$m[1]] = $o;
    $save();
    $u = $o['purchase_units'][0];
    http_response_code(201);
    exit(json_encode(['id' => $o['id'], 'status' => 'COMPLETED', 'purchase_units' => [['reference_id' => $u['reference_id'] ?? '', 'payments' => ['captures' => [
        ['id' => 'CAP' . strtoupper(bin2hex(random_bytes(6))), 'status' => 'COMPLETED', 'custom_id' => $u['custom_id'] ?? '', 'amount' => $u['amount']]]]]]]));
}
if ($method === 'POST' && $path === '/v1/notifications/verify-webhook-signature') {
    exit(json_encode(['verification_status' => ($body['transmission_sig'] ?? '') === 'firma-valida' && ($body['webhook_id'] ?? '') !== '' ? 'SUCCESS' : 'FAILURE']));
}
$fail(404, 'NOT_FOUND');
