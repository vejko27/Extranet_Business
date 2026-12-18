<?php
declare(strict_types=1);

function instalarEsquemaManuales(PDO $db): void
{
    $statement = $db->prepare(
        'SELECT COUNT(*) FROM information_schema.columns
         WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
    );
    $statement->execute(['usuarios', 'area']);
    if ((int) $statement->fetchColumn() === 0) {
        $db->exec("ALTER TABLE usuarios ADD COLUMN area VARCHAR(32) NOT NULL DEFAULT ''");
    }
    $db->exec(
        "CREATE TABLE IF NOT EXISTS manuales (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            titulo VARCHAR(200) NOT NULL,
            descripcion VARCHAR(1000) NOT NULL DEFAULT '',
            area VARCHAR(32) NOT NULL,
            archivo LONGBLOB NOT NULL,
            creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX (area, titulo)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $db->exec("INSERT INTO modulos (nombre) VALUES ('Manuales y procedimientos'), ('Manuales de todas las áreas'), ('Manuales de Operaciones') ON DUPLICATE KEY UPDATE id = id");
}
