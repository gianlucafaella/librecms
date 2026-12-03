<?php
declare(strict_types=1);

/**
 * Finto endpoint token OAuth (Microsoft/Google) per i test: php -S 127.0.0.1:8094 tests/oauth-mock.php
 * Client «cid»/«csec». Codice «codice-ok» (con code_verifier) → refresh «ref-1»; refresh «ref-1» o «ref-2» → access «tok-access»
 * e refresh ruotato «ref-2». Il CMS lo usa solo con GF_OAUTH_TOKEN_URL=http://127.0.0.1:8094/token.
 */
header('Content-Type: application/json');
$p = $_POST;
$fail = function (string $err) {
    http_response_code(400);
    echo json_encode(['error' => $err, 'error_description' => "mock: $err"]);
    exit;
};
if ($_SERVER['REQUEST_URI'] !== '/token' || ($p['client_id'] ?? '') !== 'cid' || ($p['client_secret'] ?? '') !== 'csec') {
    $fail('invalid_client');
}
$b64 = fn (array $a) => rtrim(strtr(base64_encode(json_encode($a)), '+/', '-_'), '=');
if (($p['grant_type'] ?? '') === 'authorization_code') {
    if (($p['code'] ?? '') !== 'codice-ok' || strlen($p['code_verifier'] ?? '') < 43 || !str_ends_with($p['redirect_uri'] ?? '', '/admin/email/oauth')) {
        $fail('invalid_grant');
    }
    echo json_encode(['access_token' => 'tok-access', 'refresh_token' => 'ref-1', 'expires_in' => 3600,
        'id_token' => $b64(['alg' => 'none']) . '.' . $b64(['email' => 'negozio@example.test']) . '.x']);
    exit;
}
if (($p['grant_type'] ?? '') === 'refresh_token' && in_array($p['refresh_token'] ?? '', ['ref-1', 'ref-2'], true)) {
    echo json_encode(['access_token' => 'tok-access', 'refresh_token' => 'ref-2', 'expires_in' => 3600]);
    exit;
}
$fail('invalid_grant');
