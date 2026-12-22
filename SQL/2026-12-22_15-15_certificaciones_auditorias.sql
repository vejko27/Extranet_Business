-- Cambio aplicado localmente el 22/12/2026 a las 15:15.
-- Revisa las copias de seguridad antes de ejecutar.
START TRANSACTION;

INSERT INTO modulos (nombre) VALUES ('Certificaciones y Auditorías')
ON DUPLICATE KEY UPDATE id = id;

CREATE TABLE IF NOT EXISTS certificaciones_auditorias (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    titulo VARCHAR(200) NOT NULL,
    tipo ENUM('certificacion', 'auditoria') NOT NULL,
    entidad VARCHAR(200) NOT NULL DEFAULT '',
    fecha_documento DATE NULL,
    descripcion VARCHAR(1000) NOT NULL DEFAULT '',
    nombre_archivo VARCHAR(255) NOT NULL,
    archivo LONGBLOB NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (tipo, fecha_documento),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permisos (rol_id, modulo_id, ver, crear, editar, eliminar)
SELECT r.id, m.id, 1, 1, 0, 0
FROM roles r
CROSS JOIN modulos m
WHERE r.nombre = 'Ing.Industrial' AND m.nombre = 'Certificaciones y Auditorías'
ON DUPLICATE KEY UPDATE ver = VALUES(ver), crear = VALUES(crear), editar = VALUES(editar), eliminar = VALUES(eliminar);

INSERT INTO permisos (rol_id, modulo_id, ver, crear, editar, eliminar)
SELECT r.id, m.id, 1, 0, 0, 0
FROM roles r
CROSS JOIN modulos m
WHERE r.nombre = 'Gerencia General' AND m.nombre = 'Certificaciones y Auditorías'
ON DUPLICATE KEY UPDATE ver = VALUES(ver), crear = VALUES(crear), editar = VALUES(editar), eliminar = VALUES(eliminar);

COMMIT;
