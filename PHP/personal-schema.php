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
            clase_documento VARCHAR(150) NOT NULL DEFAULT '',
            vencimiento DATE NULL DEFAULT NULL,
            no_vence TINYINT(1) NOT NULL DEFAULT 0,
            contenido LONGBLOB NOT NULL,
            creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (personal_id) REFERENCES personal(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $statement = $db->prepare(
        'SELECT COUNT(*) FROM information_schema.columns
         WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
    );
    $statement->execute(['personal_documentos', 'clase_documento']);
    if ((int) $statement->fetchColumn() === 0) {
        $db->exec("ALTER TABLE personal_documentos ADD COLUMN clase_documento VARCHAR(150) NOT NULL DEFAULT ''");
    }
    $statement->execute(['personal_documentos', 'vencimiento']);
    if ((int) $statement->fetchColumn() === 0) {
        $db->exec('ALTER TABLE personal_documentos ADD COLUMN vencimiento DATE NULL DEFAULT NULL');
    }
    $statement->execute(['personal_documentos', 'no_vence']);
    if ((int) $statement->fetchColumn() === 0) {
        $db->exec('ALTER TABLE personal_documentos ADD COLUMN no_vence TINYINT(1) NOT NULL DEFAULT 0');
    }
    $db->exec(
        "CREATE TABLE IF NOT EXISTS personal_documentos_checklist (
            personal_id INT UNSIGNED NOT NULL,
            documento VARCHAR(40) NOT NULL,
            recibido TINYINT(1) NOT NULL DEFAULT 0,
            vencimiento DATE NULL DEFAULT NULL,
            PRIMARY KEY (personal_id, documento),
            FOREIGN KEY (personal_id) REFERENCES personal(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $db->exec(
        "CREATE TABLE IF NOT EXISTS entrega_boletas (
            personal_id INT UNSIGNED NOT NULL,
            anio SMALLINT UNSIGNED NOT NULL,
            periodo VARCHAR(20) NOT NULL,
            estado ENUM('pendiente', 'entregado', 'no_aplica') NOT NULL,
            PRIMARY KEY (personal_id, anio, periodo),
            FOREIGN KEY (personal_id) REFERENCES personal(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $db->exec(
        "CREATE TABLE IF NOT EXISTS personal_vacaciones (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            personal_id INT UNSIGNED NOT NULL,
            fecha_inicio DATE NOT NULL,
            fecha_fin DATE NOT NULL,
            dias DECIMAL(8,2) NOT NULL,
            INDEX (personal_id, fecha_fin),
            FOREIGN KEY (personal_id) REFERENCES personal(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $db->exec("INSERT INTO modulos (nombre) VALUES ('Recursos Humanos'), ('Control de documentos'), ('Entrega de boletas') ON DUPLICATE KEY UPDATE id = id");
}
