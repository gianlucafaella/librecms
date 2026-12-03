<?php
declare(strict_types=1);

/**
 * Solo sviluppo: crea (o reimposta) un amministratore nel CMS locale per provare l'area /admin.
 * Stampa una password temporanea; al primo accesso si configura la 2FA con la propria app e si cambia password.
 * Uso: php bin/dev-admin.php tua@email.it
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
define('PUBLIC_PATH', dirname(__DIR__) . '/public');
require dirname(__DIR__) . '/app/bootstrap.php';

use GF\Core\Config;
use GF\Core\Crypto;
use GF\Core\Database as DB;

Config::loadFile(CONFIG_PATH . '/config.php') || exit("CMS locale non installato.\n");
$email = mb_strtolower(trim($argv[1] ?? ''));
filter_var($email, FILTER_VALIDATE_EMAIL) || exit("Uso: php bin/dev-admin.php tua@email.it\n");

$temp = rtrim(strtr(base64_encode(random_bytes(12)), '+/', '-_'), '=') . '!7a';
$now = date('Y-m-d H:i:s');
$row = ['password_hash' => Crypto::hashPassword($temp), 'role' => 'admin', 'status' => 'active', 'totp_enabled' => 0, 'totp_secret_enc' => null,
    'totp_last_step' => null, 'must_change_password' => 1, 'updated_at' => $now];
if ($id = DB::value('SELECT id FROM gf_users WHERE email = ?', [$email])) {
    DB::run('UPDATE gf_users SET ' . implode(', ', array_map(fn ($k) => "`$k` = ?", array_keys($row))) . ' WHERE id = ?', [...array_values($row), $id]);
    DB::run('DELETE FROM gf_recovery_codes WHERE user_id = ?', [$id]);
    echo "Utente esistente reimpostato.\n";
} else {
    DB::insert('gf_users', $row + ['email' => $email, 'display_name' => 'Amministratore', 'created_at' => $now]);
    echo "Amministratore creato.\n";
}
foreach (glob(STORAGE_PATH . '/ratelimit/*.json') ?: [] as $f) {
    @unlink($f); // sblocca eventuali tentativi falliti precedenti
}
echo "\nAccedi a http://localhost:8080/admin\n  Email:    $email\n  Password temporanea: $temp\n\n"
    . "Al primo accesso: inquadra il QR con la tua app Authenticator, salva i codici di recupero e scegli una nuova password.\n";
