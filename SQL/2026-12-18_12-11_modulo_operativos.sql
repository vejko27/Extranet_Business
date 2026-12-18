-- Registra el módulo sin asignar permisos a los roles existentes.
INSERT INTO modulos (nombre) VALUES ('Operativos')
ON DUPLICATE KEY UPDATE id = id;
