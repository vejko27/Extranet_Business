<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/database.php';
require __DIR__ . '/personal-schema.php';

try {
    instalarEsquemaPersonal(database());
    fwrite(STDOUT, "Módulo Recursos Humanos instalado correctamente.\n");
} catch (PDOException | RuntimeException $exception) {
    error_log('Smart Business instalación de personal: ' . $exception->getMessage());
    fwrite(STDERR, "No fue posible instalar Recursos Humanos. Revisa la configuración y los permisos de la base de datos.\n");
    exit(1);
}
