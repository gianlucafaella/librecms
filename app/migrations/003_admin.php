<?php
// Fase 2: obbligo di cambio password per utenti creati con password temporanea.
// ALTER idempotente: controlla information_schema prima di aggiungere la colonna.
return [
    function (PDO $pdo): void {
        $exists = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gf_users' AND COLUMN_NAME = 'must_change_password'")->fetchColumn();
        if (!$exists) {
            $pdo->exec('ALTER TABLE gf_users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0 AFTER status');
        }
    },
];
