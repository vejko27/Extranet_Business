<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../PHP_MAILER_COBRANZAS/funciones.php';

$clients = [[
    'anio' => 2026,
    'mes' => 12,
    'cliente_codigo' => '20500100101',
    'cliente_nombre' => 'Cliente de prueba',
    'vencimiento_mas_antiguo' => '2026-12-01',
    'dias_vencido' => 28,
    'documentos' => 2,
    'deuda_pen' => 1500.50,
    'deuda_usd' => 300.25,
]];
$mail = crearCorreoAlertasCobranzas(
    $clients,
    new DateTimeImmutable('2026-12-29'),
    ['archivo' => 'reporte-prueba.xls', 'desde' => '2018-04-10', 'hasta' => '2026-12-28'],
    'cid:test-logo'
);

$checks = [
    'width:100%;max-width:760px' => 'El contenedor principal no está limitado.',
    'Clientes vencidos' => 'Falta el indicador de clientes.',
    'Documentos pendientes' => 'Falta el indicador de documentos.',
    'S/ 1,500.50' => 'El formato de soles es incorrecto.',
    'US$ 300.25' => 'El formato de dólares es incorrecto.',
    'border-spacing:8px 0' => 'Las tarjetas no conservan separación compatible con correo.',
    'Cliente de prueba' => 'No se incluye el detalle del cliente.',
];
foreach ($checks as $needle => $message) {
    if (!str_contains($mail['html'], $needle)) {
        throw new RuntimeException($message);
    }
}

echo "Pruebas del diseño de alertas correctas.\n";
