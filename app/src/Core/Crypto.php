<?php
declare(strict_types=1);

namespace GF\Core;

/**
 * Cifratura simmetrica autenticata (libsodium XSalsa20-Poly1305) per i segreti TOTP.
 * La chiave vive in app/config/secret.key, separata dal database.
 */
final class Crypto
{
    private static ?string $key = null;

    public static function keyFile(): string
    {
        return CONFIG_PATH . '/secret.key';
    }

    public static function generateKeyFile(): void
    {
        if (is_file(self::keyFile())) {
            return;
        }
        file_put_contents(self::keyFile(), sodium_bin2base64(sodium_crypto_secretbox_keygen(), SODIUM_BASE64_VARIANT_ORIGINAL), LOCK_EX);
        @chmod(self::keyFile(), 0600);
    }

    private static function key(): string
    {
        if (self::$key === null) {
            $raw = @file_get_contents(self::keyFile());
            if ($raw === false) {
                throw new \RuntimeException('Chiave di cifratura mancante');
            }
            self::$key = sodium_base642bin(trim($raw), SODIUM_BASE64_VARIANT_ORIGINAL);
        }
        return self::$key;
    }

    /** HMAC con una chiave derivata (contesto separato da quella di cifratura). */
    public static function mac(string $data): string
    {
        return hash_hmac('sha256', $data, hash_hmac('sha256', 'gf-mac-v1', self::key(), true));
    }

    public static function encrypt(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return 'v1:' . sodium_bin2base64($nonce . sodium_crypto_secretbox($plain, $nonce, self::key()), SODIUM_BASE64_VARIANT_ORIGINAL);
    }

    public static function decrypt(string $payload): string
    {
        if (!str_starts_with($payload, 'v1:')) {
            throw new \RuntimeException('Formato cifrato non valido');
        }
        $raw = sodium_base642bin(substr($payload, 3), SODIUM_BASE64_VARIANT_ORIGINAL);
        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, self::key());
        if ($plain === false) {
            throw new \RuntimeException('Decifratura fallita');
        }
        return $plain;
    }

    public static function hashPassword(string $password): string
    {
        return defined('PASSWORD_ARGON2ID')
            ? password_hash($password, PASSWORD_ARGON2ID)
            : password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }
}
