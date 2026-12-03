<?php
declare(strict_types=1);

/**
 * Genera un token di installazione monouso.
 * Nel pacchetto finisce SOLO il verificatore (hash SHA-256); il token in chiaro
 * viene scritto fuori dalla document root (cartella di output indicata) per la consegna separata.
 *
 * Uso: php bin/make-install-token.php <cartella-config> <file-token-output>
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
[$_, $configDir, $tokenFile] = $argv + [null, __DIR__ . '/../app/config', __DIR__ . '/../dist/INSTALL-TOKEN.txt'];

$token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', 'Kq'), '=');
if (!is_dir(dirname($tokenFile))) {
    mkdir(dirname($tokenFile), 0700, true);
}
file_put_contents($configDir . '/install.verifier', 'sha256:' . hash('sha256', $token) . "\n");
file_put_contents($tokenFile, "Token di installazione (monouso, NON caricare sul server):\n$token\n");
@chmod($tokenFile, 0600);
fwrite(STDOUT, "Verificatore scritto in $configDir/install.verifier\nToken salvato in $tokenFile\n");
