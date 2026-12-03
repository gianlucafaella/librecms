<?php
declare(strict_types=1);

namespace GF\Services;

use GF\Core\Database as DB;

/**
 * Token personali per l'API contenuti. Il token in chiaro è mostrato una sola volta;
 * nel DB resta solo l'hash SHA-256 (il token ha 256 bit casuali, quindi un hash veloce è adeguato).
 */
final class ApiTokens
{
    public const SCOPES = [
        'content:read' => 'Lettura di contenuti, pagine e media',
        'content:write' => 'Creazione e modifica di contenuti e pagine',
        'media:write' => 'Caricamento di media',
    ];
    public const PREFIX = 'gfk_';

    /** @return string token in chiaro */
    public static function create(int $userId, string $name, array $scopes, ?int $days): string
    {
        $scopes = array_values(array_intersect(array_keys(self::SCOPES), [...$scopes, 'content:read']));
        $token = self::PREFIX . bin2hex(random_bytes(32));
        DB::insert('gf_api_tokens', [
            'user_id' => $userId,
            'name' => mb_substr(strip_tags($name), 0, 100) ?: 'Token',
            'token_hash' => hash('sha256', $token),
            'scopes' => implode(' ', $scopes),
            'expires_at' => $days ? date('Y-m-d H:i:s', time() + $days * 86400) : null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        return $token;
    }

    /** Restituisce token + utente se valido, attivo e non scaduto. */
    public static function find(string $token): ?array
    {
        if (!preg_match('/^' . self::PREFIX . '[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $row = DB::one("SELECT t.id AS token_id, t.name AS token_name, t.scopes, t.expires_at, u.id, u.email, u.display_name, u.role
            FROM gf_api_tokens t JOIN gf_users u ON u.id = t.user_id
            WHERE t.token_hash = ? AND u.status = 'active' AND u.totp_enabled = 1 AND (t.expires_at IS NULL OR t.expires_at > NOW())", [hash('sha256', $token)]);
        if ($row) {
            DB::run('UPDATE gf_api_tokens SET last_used_at = NOW() WHERE id = ?', [$row['token_id']]);
            $row['scopes'] = explode(' ', $row['scopes']);
        }
        return $row;
    }

    public static function forUser(int $userId): array
    {
        return DB::all('SELECT id, name, scopes, last_used_at, expires_at, created_at FROM gf_api_tokens WHERE user_id = ? ORDER BY id DESC', [$userId]);
    }

    public static function revoke(int $userId, int $id): bool
    {
        return DB::run('DELETE FROM gf_api_tokens WHERE id = ? AND user_id = ?', [$id, $userId]) === 1;
    }
}
