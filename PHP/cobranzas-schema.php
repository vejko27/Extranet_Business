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
    $db->exec("CREATE TABLE IF NOT EXISTS cobranzas_estados_pago (
        cliente_codigo VARCHAR(100) NOT NULL,
        documento VARCHAR(150) NOT NULL,
        estado_pago ENUM('Pendiente', 'Pagado') NOT NULL DEFAULT 'Pendiente',
        pagado_en DATETIME NULL,
        pagado_por INT UNSIGNED NULL,
        fecha_ingreso DATE NULL,
        PRIMARY KEY (cliente_codigo, documento),
        FOREIGN KEY (pagado_por) REFERENCES usuarios(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS cobranzas_alertas_email (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        semana_inicio DATE NOT NULL,
        clientes INT UNSIGNED NOT NULL DEFAULT 0,
        documentos INT UNSIGNED NOT NULL DEFAULT 0,
        destinatarios TEXT NOT NULL,
        enviado TINYINT(1) NOT NULL DEFAULT 0,
        creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        enviado_en DATETIME NULL,
        UNIQUE KEY cobranzas_alertas_email_semana (semana_inicio)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $hasBankDate = (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cobranzas_estados_pago' AND COLUMN_NAME = 'fecha_ingreso'")->fetchColumn();
    if ($hasBankDate === 0) {
        $db->exec('ALTER TABLE cobranzas_estados_pago ADD COLUMN fecha_ingreso DATE NULL');
    }
    $db->exec("CREATE TABLE IF NOT EXISTS cobranzas_adjuntos (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(255) NOT NULL,
        tipo VARCHAR(10) NOT NULL,
        tamano INT UNSIGNED NOT NULL,
        contenido LONGBLOB NOT NULL,
        creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        creado_por INT UNSIGNED NULL,
        FOREIGN KEY (creado_por) REFERENCES usuarios(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS cobranzas_observaciones (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        cliente_codigo VARCHAR(100) NOT NULL,
        observacion VARCHAR(1000) NOT NULL,
        creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        creado_por INT UNSIGNED NULL,
        editado_en DATETIME NULL,
        editado_por INT UNSIGNED NULL,
        KEY cobranzas_observaciones_cliente (cliente_codigo, creado_en),
        FOREIGN KEY (creado_por) REFERENCES usuarios(id) ON DELETE SET NULL,
        FOREIGN KEY (editado_por) REFERENCES usuarios(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $hasEditColumns = (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cobranzas_observaciones' AND COLUMN_NAME = 'editado_en'")->fetchColumn();
    if ($hasEditColumns === 0) {
        $db->exec('ALTER TABLE cobranzas_observaciones
            ADD COLUMN editado_en DATETIME NULL,
            ADD COLUMN editado_por INT UNSIGNED NULL,
            ADD FOREIGN KEY (editado_por) REFERENCES usuarios(id) ON DELETE SET NULL');
    }
    $db->exec("CREATE TABLE IF NOT EXISTS cobranzas_observacion_adjuntos (
        observacion_id BIGINT UNSIGNED NOT NULL,
        adjunto_id BIGINT UNSIGNED NOT NULL,
        PRIMARY KEY (observacion_id, adjunto_id),
        FOREIGN KEY (observacion_id) REFERENCES cobranzas_observaciones(id) ON DELETE CASCADE,
        FOREIGN KEY (adjunto_id) REFERENCES cobranzas_adjuntos(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
