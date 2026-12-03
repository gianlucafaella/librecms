<?php
declare(strict_types=1);

namespace GF\Core;

/** Registro delle attività (accessi, modifiche, operazioni di sicurezza). */
final class Audit
{
    public static function log(string $action, string $detail = '', ?int $userId = null): void
    {
        Database::insert('gf_audit_log', [
            'user_id' => $userId ?? (Auth::id() ?: null),
            'action' => $action,
            'detail' => mb_substr($detail, 0, 1000),
            'ip' => client_ip(),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }
}
