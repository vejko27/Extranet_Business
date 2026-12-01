<?php
declare(strict_types=1);

function instalarEsquemaPersonal(PDO $db): void
{
    $db->exec(
        "CREATE TABLE IF NOT EXISTS personal (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            apellido_paterno VARCHAR(100) NOT NULL,
            apellido_materno VARCHAR(100) NOT NULL DEFAULT '',
            nombres VARCHAR(100) NOT NULL,
            dni VARCHAR(30) NOT NULL DEFAULT '',
            carnet_extranjeria VARCHAR(30) NOT NULL DEFAULT '',
            pasaporte VARCHAR(30) NOT NULL DEFAULT '',
            puesto VARCHAR(150) NOT NULL DEFAULT '',
            sede VARCHAR(150) NOT NULL DEFAULT '',
            ingreso DATE NULL,
            celular VARCHAR(40) NOT NULL DEFAULT '',
            estado ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
            fecha_cese DATE NULL,
            archivado TINYINT(1) NOT NULL DEFAULT 0,
            datos LONGTEXT NOT NULL,
            foto LONGBLOB NULL,
            foto_tipo VARCHAR(30) NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $db->exec(
        "CREATE TABLE IF NOT EXISTS personal_documentos (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            personal_id INT UNSIGNED NOT NULL,
            nombre VARCHAR(255) NOT NULL,
            tipo VARCHAR(30) NOT NULL,
            contenido LONGBLOB NOT NULL,
            creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (personal_id) REFERENCES personal(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $db->exec("INSERT INTO modulos (nombre) VALUES ('Recursos Humanos') ON DUPLICATE KEY UPDATE id = id");
}
