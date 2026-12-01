<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/database.php';
require __DIR__ . '/cobranzas-schema.php';

try {
    instalarEsquemaCobranzas(database());
    fwrite(STDOUT, "Módulo Cobranzas instalado correctamente.\n");
} catch (PDOException | RuntimeException $exception) {
    error_log('Smart Business instalación de Cobranzas: ' . $exception->getMessage());
    fwrite(STDERR, "No fue posible instalar Cobranzas. Revisa la configuración y los permisos de la base de datos.\n");
    exit(1);
}
