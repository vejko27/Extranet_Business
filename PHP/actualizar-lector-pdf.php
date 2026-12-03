<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/database.php';

try {
    database()->exec("INSERT INTO modulos (nombre) VALUES ('Lector de PDFs sin Nombre')
        ON DUPLICATE KEY UPDATE id = id");
    fwrite(STDOUT, "Módulo Lector de PDFs sin Nombre registrado correctamente.\n");
} catch (PDOException | RuntimeException $exception) {
    error_log('Smart Business instalación del lector PDF: ' . $exception->getMessage());
    fwrite(STDERR, "No fue posible registrar el lector PDF. Revisa la configuración y los permisos de la base de datos.\n");
    exit(1);
}
