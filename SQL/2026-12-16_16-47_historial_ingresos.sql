CREATE TABLE IF NOT EXISTS historial_ingresos (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    ingresado_en DATETIME(6) NOT NULL,
    KEY historial_fecha (ingresado_en, id),
    KEY historial_usuario_fecha (usuario_id, ingresado_en, id),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
