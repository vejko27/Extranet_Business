<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/database.php';
require __DIR__ . '/manuales-schema.php';

try {
    instalarEsquemaManuales(database());
    fwrite(STDOUT, "Módulo Manuales y procedimientos instalado correctamente.\n");
} catch (PDOException | RuntimeException $exception) {
    error_log('Smart Business instalación de manuales: ' . $exception->getMessage());
    fwrite(STDERR, "No fue posible instalar manuales. Revisa la configuración y los permisos de la base de datos.\n");
    exit(1);
}
