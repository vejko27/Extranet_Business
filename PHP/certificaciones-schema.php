<?php
declare(strict_types=1);

function instalarEsquemaCertificaciones(PDO $db): void
{
    $db->exec(
        "CREATE TABLE IF NOT EXISTS certificaciones_auditorias (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            titulo VARCHAR(200) NOT NULL,
            tipo ENUM('certificacion', 'auditoria') NOT NULL,
            entidad VARCHAR(200) NOT NULL DEFAULT '',
            fecha_documento DATE NULL,
            fecha_vencimiento DATE NULL,
            descripcion VARCHAR(1000) NOT NULL DEFAULT '',
            nombre_archivo VARCHAR(255) NOT NULL,
            archivo LONGBLOB NOT NULL,
            usuario_id INT UNSIGNED NOT NULL,
            creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX (tipo, fecha_documento),
            INDEX (fecha_vencimiento),
            FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $db->exec("INSERT INTO modulos (nombre) VALUES ('Certificaciones y Auditorías')
        ON DUPLICATE KEY UPDATE id = id");
}
