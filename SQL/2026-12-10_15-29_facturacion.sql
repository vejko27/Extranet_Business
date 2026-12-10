INSERT INTO roles (nombre) VALUES ('Facturación')
ON DUPLICATE KEY UPDATE id = id;
