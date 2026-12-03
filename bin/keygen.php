<?php
declare(strict_types=1);

/**
 * Genera la coppia di chiavi Ed25519 per firmare i pacchetti di aggiornamento.
 * La chiave privata resta SOLO sul PC di sviluppo, fuori dal progetto (non va mai nel repository né sul server).
 * Uso: php bin/keygen.php [--site=gianlucafaella] [--file=percorso-chiave]
 *   default: %USERPROFILE%/.<pacchetto-del-sito>/release-signing.key (una chiave distinta per ogni sito)
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/lib-release.php';

$opts = getopt('', ['site:', 'file:']);
$file = $opts['file'] ?? signing_key_path(load_site(dirname(__DIR__), $opts['site'] ?? 'gianlucafaella')['package']);
if (is_file($file)) {
    fwrite(STDERR, "Esiste già una chiave in $file: non la sovrascrivo.\nSe la perdi o la cambi, i siti installati non accetteranno più i tuoi aggiornamenti finché non aggiorni app/config/release.pub sul server.\n");
    exit(1);
}
@mkdir(dirname($file), 0700, true);
$pair = sodium_crypto_sign_keypair();
file_put_contents($file, base64_encode(sodium_crypto_sign_secretkey($pair)) . "\n");
@chmod($file, 0600);
echo "Chiave privata: $file\n";
echo 'Chiave pubblica (inclusa automaticamente nei pacchetti): ' . base64_encode(sodium_crypto_sign_publickey($pair)) . "\n";
echo "Fanne una copia di sicurezza offline (es. nel password manager): senza di essa non potrai firmare aggiornamenti.\n";
