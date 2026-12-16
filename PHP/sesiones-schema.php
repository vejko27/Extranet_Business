<?php
declare(strict_types=1);

function instalarEsquemaSesiones(PDO $db): void
{
    $db->exec(
        "CREATE TABLE IF NOT EXISTS sesiones_usuarios (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            usuario_id INT UNSIGNED NOT NULL,
            version_sesion INT UNSIGNED NOT NULL,
            token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            ip VARCHAR(45) CHARACTER SET ascii DEFAULT NULL,
            iniciada_en DATETIME(6) NOT NULL,
            ultima_actividad DATETIME(6) NOT NULL,
            UNIQUE KEY sesiones_token_unico (token_hash),
            KEY sesiones_actividad (ultima_actividad),
            KEY sesiones_usuario (usuario_id),
            FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $db->exec(
        "CREATE TABLE IF NOT EXISTS historial_ingresos (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            usuario_id INT UNSIGNED NOT NULL,
            ingresado_en DATETIME(6) NOT NULL,
            KEY historial_fecha (ingresado_en, id),
            KEY historial_usuario_fecha (usuario_id, ingresado_en, id),
            FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}
