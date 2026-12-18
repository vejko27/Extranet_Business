-- El rol Supervisor de Operaciones debe existir antes de aplicar esta migración.
START TRANSACTION;
INSERT INTO modulos (nombre) VALUES ('Manuales de Operaciones')
ON DUPLICATE KEY UPDATE id = id;

INSERT INTO permisos (rol_id, modulo_id, ver, crear, editar, eliminar)
VALUES (
    (SELECT id FROM roles WHERE nombre = 'Supervisor de Operaciones'),
    (SELECT id FROM modulos WHERE nombre = 'Manuales de Operaciones'),
    1, 0, 0, 0
)
ON DUPLICATE KEY UPDATE ver = 1;
COMMIT;
