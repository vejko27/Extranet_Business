CREATE TABLE IF NOT EXISTS cobranzas_alertas_email (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    semana_inicio DATE NOT NULL,
    clientes INT UNSIGNED NOT NULL DEFAULT 0,
    documentos INT UNSIGNED NOT NULL DEFAULT 0,
    destinatarios TEXT NOT NULL,
    enviado TINYINT(1) NOT NULL DEFAULT 0,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    enviado_en DATETIME NULL,
    UNIQUE KEY cobranzas_alertas_email_semana (semana_inicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
