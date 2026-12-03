<?php
// Modulo music: artisti delle canzoni (taxonomy artist) come voci di gf_terms collegate ai contenuti con gf_entry_terms.
// Aggiunge a gf_terms descrizione e immagine; ripetibile (le colonne si aggiungono solo se mancano).
return [
    function (PDO $pdo): void {
        $cols = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gf_terms'")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('description', $cols, true)) {
            $pdo->exec('ALTER TABLE gf_terms ADD COLUMN description TEXT NULL');
        }
        if (!in_array('cover_media_id', $cols, true)) {
            $pdo->exec('ALTER TABLE gf_terms ADD COLUMN cover_media_id INT UNSIGNED NULL');
        }
    },
];
