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

$analysis = calcularAnalisisCobranzas($documents, 'PEN');
assertAnalisisCobranzas((float) $analysis['cartera'] === 200.0, 'La cartera no suma los saldos positivos.');
assertAnalisisCobranzas((float) $analysis['cobrado'] === 25.0, 'El cobrado no excluye los documentos pendientes.');
assertAnalisisCobranzas((float) $analysis['pendiente'] === 175.0, 'El pendiente incluye documentos pagados.');
assertAnalisisCobranzas((float) $analysis['vencido'] === 100.0, 'La mora no separa los importes vencidos.');
assertAnalisisCobranzas((float) $analysis['por_vencer'] === 50.0, 'El saldo por vencer es incorrecto.');
assertAnalisisCobranzas((float) $analysis['sin_vencimiento'] === 25.0, 'El saldo sin vencimiento es incorrecto.');
assertAnalisisCobranzas((float) $analysis['saldo_favor'] === 10.0, 'El saldo a favor no se informa por separado.');
assertAnalisisCobranzas((int) $analysis['documentos'] === 3, 'El conteo de documentos incluye cobrados.');
assertAnalisisCobranzas((int) $analysis['clientes'] === 2, 'El conteo de clientes incluye deuda a favor o pagada.');
assertAnalisisCobranzas(abs($analysis['tasa_cobranza'] - 12.5) < 0.001, 'La tasa de cobranza es incorrecta.');
assertAnalisisCobranzas((float) $analysis['aging']['atraso_31_60'] === 100.0, 'La antigüedad de 31 a 60 días es incorrecta.');
assertAnalisisCobranzas((float) $analysis['clientes_deuda'][0]['deuda'] === 150.0, 'La concentración por cliente no está ordenada por deuda.');
assertAnalisisCobranzas(abs($analysis['concentracion'] - 85.7142857) < 0.001, 'La concentración del cliente principal es incorrecta.');
assertAnalisisCobranzas((float) $analysis['meses']['2026-01']['cobrado'] === 25.0, 'La serie mensual no agrupa lo cobrado.');

$empty = calcularAnalisisCobranzas([], 'USD');
assertAnalisisCobranzas($empty['pendiente'] === 0.0 && $empty['tasa_cobranza'] === 0.0, 'El análisis vacío genera división entre cero.');

try {
    calcularAnalisisCobranzas([], 'EUR');
    throw new RuntimeException('Se aceptó una moneda no permitida.');
} catch (InvalidArgumentException) {
}

echo "Pruebas del análisis de cobranzas correctas.\n";
