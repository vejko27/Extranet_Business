<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../cobranzas-datos.php';

function assertAnalisisCobranzas(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$documents = [
    [
        'cliente_codigo' => 'A', 'cliente_nombre' => 'Cliente A', 'documento' => 'A-1',
        'saldo_pen' => '100', 'vencimiento_documento' => '2026-01-10', 'emision' => '2025-12-01',
        'dias_vencidos' => 40, 'estado_pago' => 'Pendiente',
    ],
    [
        'cliente_codigo' => 'A', 'cliente_nombre' => 'Cliente A', 'documento' => 'A-2',
        'saldo_pen' => '50', 'vencimiento_documento' => '2026-02-10', 'emision' => '2026-01-01',
        'dias_vencidos' => -10, 'estado_pago' => 'Pendiente',
    ],
    [
        'cliente_codigo' => 'B', 'cliente_nombre' => 'Cliente B', 'documento' => 'B-1',
        'saldo_pen' => '25', 'vencimiento_documento' => null, 'emision' => '2026-01-05',
        'dias_vencidos' => null, 'estado_pago' => 'Pendiente',
    ],
    [
        'cliente_codigo' => 'B', 'cliente_nombre' => 'Cliente B', 'documento' => 'B-2',
        'saldo_pen' => '25', 'vencimiento_documento' => '2026-01-20', 'emision' => '2025-12-15',
        'dias_vencidos' => 10, 'estado_pago' => 'Pagado',
    ],
    [
        'cliente_codigo' => 'C', 'cliente_nombre' => 'Cliente C', 'documento' => 'C-1',
        'saldo_pen' => '-10', 'vencimiento_documento' => null, 'emision' => '2026-01-01',
        'dias_vencidos' => null, 'estado_pago' => 'Pendiente',
    ],
];

$paidDocuments = [
    [
        'cliente_codigo' => 'B', 'cliente_nombre' => 'Cliente B', 'documento' => 'B-2',
        'saldo_pen' => '25', 'fecha_ingreso' => '2026-01-20',
    ],
    [
        'cliente_codigo' => 'D', 'cliente_nombre' => 'Cliente histórico',
        'documento' => 'D-1', 'saldo_pen' => '75', 'fecha_ingreso' => '2026-01-25',
    ],
];
$analysis = calcularAnalisisCobranzas($documents, 'PEN', $paidDocuments);
assertAnalisisCobranzas((float) $analysis['cartera'] === 300.0, 'El total analizado no combina cobrado histórico y pendiente actual.');
assertAnalisisCobranzas((float) $analysis['cobrado'] === 100.0, 'El cobrado no usa el reporte histórico por fecha de banco.');
assertAnalisisCobranzas((float) $analysis['pendiente'] === 200.0, 'El pendiente excluye un saldo que continúa en el reporte.');
assertAnalisisCobranzas((float) $analysis['vencido'] === 125.0, 'La mora no conserva los importes del último reporte.');
assertAnalisisCobranzas((float) $analysis['por_vencer'] === 50.0, 'El saldo por vencer es incorrecto.');
assertAnalisisCobranzas((float) $analysis['sin_vencimiento'] === 25.0, 'El saldo sin vencimiento es incorrecto.');
assertAnalisisCobranzas((float) $analysis['saldo_favor'] === 10.0, 'El saldo a favor no se informa por separado.');
assertAnalisisCobranzas((int) $analysis['documentos'] === 4, 'El conteo de documentos excluye saldos pendientes marcados como pagados.');
assertAnalisisCobranzas((int) $analysis['clientes'] === 2, 'El conteo de clientes incluye deuda a favor o pagada.');
assertAnalisisCobranzas((int) $analysis['documentos_cobrados'] === 2, 'El conteo cobrado no usa el reporte de pagos.');
assertAnalisisCobranzas(abs($analysis['tasa_cobranza'] - 33.333333) < 0.001, 'La tasa de cobranza es incorrecta.');
assertAnalisisCobranzas((float) $analysis['aging']['atraso_1_30'] === 25.0, 'La antigüedad no conserva el saldo marcado como pagado.');
assertAnalisisCobranzas((float) $analysis['aging']['atraso_31_60'] === 100.0, 'La antigüedad de 31 a 60 días es incorrecta.');
assertAnalisisCobranzas((float) $analysis['clientes_deuda'][0]['deuda'] === 150.0, 'La concentración por cliente no está ordenada por deuda.');
assertAnalisisCobranzas((int) $analysis['clientes_deuda'][0]['dias_vencidos_maximos'] === 40, 'Los días vencidos del cliente no usan el documento más antiguo.');
assertAnalisisCobranzas((int) $analysis['clientes_deuda'][0]['anio_deuda'] === 2026, 'El año de deuda no usa el vencimiento más antiguo.');
assertAnalisisCobranzas(abs($analysis['concentracion'] - 75.0) < 0.001, 'La concentración del cliente principal es incorrecta.');
assertAnalisisCobranzas($analysis['clientes_deuda'][0]['potencial'] === 'alto', 'El cliente principal no quedó como potencial alto.');
assertAnalisisCobranzas((int) $analysis['potenciales']['alto']['clientes'] === 1, 'La segmentación no separa el primer 50% del potencial.');
assertAnalisisCobranzas(abs((float) $analysis['potenciales']['medio']['deuda'] - 50.0) < 0.001, 'El nivel medio no conserva el saldo pendiente del segundo cliente.');
assertAnalisisCobranzas((float) $analysis['potenciales']['bajo']['deuda'] === 0.0, 'El nivel bajo asigna deuda que no corresponde.');
assertAnalisisCobranzas((float) $analysis['meses']['2026-01']['cobrado'] === 100.0, 'La serie mensual no agrupa el ingreso en banco.');

$empty = calcularAnalisisCobranzas([], 'USD');
assertAnalisisCobranzas($empty['pendiente'] === 0.0 && $empty['tasa_cobranza'] === 0.0, 'El análisis vacío genera división entre cero.');

try {
    calcularAnalisisCobranzas([], 'EUR');
    throw new RuntimeException('Se aceptó una moneda no permitida.');
} catch (InvalidArgumentException) {
}

echo "Pruebas del análisis de cobranzas correctas.\n";
