<?php
declare(strict_types=1);

function instalarEsquemaClientes(PDO $db): void
{
    $db->exec(
        "CREATE TABLE IF NOT EXISTS clientes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            razon_social VARCHAR(200) NOT NULL,
            ruc VARCHAR(30) NOT NULL DEFAULT '',
            tipo VARCHAR(16) NOT NULL DEFAULT '',
            certificado VARCHAR(100) NOT NULL DEFAULT '',
            acuerdo_seguridad VARCHAR(16) NOT NULL DEFAULT '',
            ddjj VARCHAR(16) NOT NULL DEFAULT '',
            estado VARCHAR(16) NOT NULL DEFAULT '',
            motivo_pendiente VARCHAR(500) NOT NULL DEFAULT '',
            archivado TINYINT(1) NOT NULL DEFAULT 0,
            fecha_registro DATETIME NULL DEFAULT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $statement = $db->prepare(
        'SELECT COUNT(*) FROM information_schema.columns
         WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
    );
    $statement->execute(['clientes', 'archivado']);
    if ((int) $statement->fetchColumn() === 0) {
        $db->exec('ALTER TABLE clientes ADD COLUMN archivado TINYINT(1) NOT NULL DEFAULT 0');
    }
    $statement->execute(['clientes', 'fecha_registro']);
    if ((int) $statement->fetchColumn() === 0) {
        $db->exec('ALTER TABLE clientes ADD COLUMN fecha_registro DATETIME NULL DEFAULT NULL');
    }
    $statement->execute(['clientes', 'motivo_pendiente']);
    if ((int) $statement->fetchColumn() === 0) {
        $db->exec("ALTER TABLE clientes ADD COLUMN motivo_pendiente VARCHAR(500) NOT NULL DEFAULT ''");
    }
    $db->exec(
        "CREATE TABLE IF NOT EXISTS basc_matriz_clientes (
            cliente_id INT UNSIGNED NOT NULL PRIMARY KEY,
            rubro VARCHAR(100) NOT NULL DEFAULT '',
            cadena_suministro VARCHAR(2) NOT NULL DEFAULT '',
            contacto_mercaderia VARCHAR(2) NOT NULL DEFAULT '',
            menos_dos_anos VARCHAR(2) NOT NULL DEFAULT '',
            sin_certificacion VARCHAR(2) NOT NULL DEFAULT '',
            sin_historial VARCHAR(2) NOT NULL DEFAULT '',
            FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $db->exec(
        "CREATE TABLE IF NOT EXISTS basc_documento (
            id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            codigo VARCHAR(100) NOT NULL,
            version VARCHAR(40) NOT NULL,
            fecha DATE NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $db->exec(
        "INSERT INTO basc_documento (id, codigo, version, fecha) VALUES (1, 'SBC.R.043', '002', '2026-11-11')
         ON DUPLICATE KEY UPDATE id = id"
    );
    $db->exec("INSERT INTO modulos (nombre) VALUES ('Clientes'), ('Operativos'), ('BASC Comercial'), ('BASC Documento') ON DUPLICATE KEY UPDATE id = id");
}
