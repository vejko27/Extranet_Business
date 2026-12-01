<?php
declare(strict_types=1);

function instalarEsquemaCobranzas(PDO $db): void
{
    $db->exec("INSERT INTO modulos (nombre) VALUES ('Cobranzas') ON DUPLICATE KEY UPDATE id = id");
    $db->exec("CREATE TABLE IF NOT EXISTS cobranzas_importaciones (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        archivo VARCHAR(255) NOT NULL,
        huella CHAR(64) NOT NULL,
        desde DATE NOT NULL,
        hasta DATE NOT NULL,
        registros INT UNSIGNED NOT NULL,
        usuario_id INT UNSIGNED NOT NULL,
        creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY cobranzas_huella (huella),
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS cobranzas_documentos (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        importacion_id BIGINT UNSIGNED NOT NULL,
        fila INT UNSIGNED NOT NULL,
        cliente_codigo VARCHAR(100) NOT NULL,
        cliente_nombre VARCHAR(255) NOT NULL,
        emision DATE NOT NULL,
        recepcion DATE NULL,
        vencimiento_documento DATE NULL,
        eta DATE NULL,
        vencimiento DATE NOT NULL,
        documento VARCHAR(150) NOT NULL,
        orden VARCHAR(150) NOT NULL DEFAULT '',
        master VARCHAR(150) NOT NULL DEFAULT '',
        house VARCHAR(150) NOT NULL DEFAULT '',
        orden_compra VARCHAR(255) NOT NULL DEFAULT '',
        referencia VARCHAR(255) NOT NULL DEFAULT '',
        tipo_cambio DECIMAL(12,4) NULL,
        cargo_pen DECIMAL(18,2) NOT NULL,
        abono_pen DECIMAL(18,2) NOT NULL,
        saldo_pen DECIMAL(18,2) NOT NULL,
        cargo_usd DECIMAL(18,2) NOT NULL,
        abono_usd DECIMAL(18,2) NOT NULL,
        saldo_usd DECIMAL(18,2) NOT NULL,
        UNIQUE KEY cobranzas_fila (importacion_id, fila),
        KEY cobranzas_vencimiento (importacion_id, vencimiento),
        FOREIGN KEY (importacion_id) REFERENCES cobranzas_importaciones(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
