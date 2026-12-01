<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../database.php';
require __DIR__ . '/../cobranzas-datos.php';

$db = database();
$db->exec('CREATE TEMPORARY TABLE cobranzas_documentos (
    importacion_id BIGINT NOT NULL,
    cliente_codigo VARCHAR(100) NOT NULL,
    cliente_nombre VARCHAR(255) NOT NULL,
    emision DATE NOT NULL,
    vencimiento_documento DATE NULL,
    vencimiento DATE NOT NULL,
    cargo_pen DECIMAL(18,2) NOT NULL,
    abono_pen DECIMAL(18,2) NOT NULL,
    saldo_pen DECIMAL(18,2) NOT NULL,
    cargo_usd DECIMAL(18,2) NOT NULL,
    abono_usd DECIMAL(18,2) NOT NULL,
    saldo_usd DECIMAL(18,2) NOT NULL
)');
$insert = $db->prepare('INSERT INTO cobranzas_documentos VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
foreach ([
    [1, 'A', 'Alfa', '2025-12-01', '2026-03-04', '2025-12-01', 100, 0, 100, 0, 0, 0],
    [1, 'A', 'Alfa', '2026-03-02', null, '2025-12-01', 40, 0, 40, 0, 0, 0],
    [1, 'A', 'Alfa', '2026-03-03', '2025-12-01', '2025-12-01', 0, 10, -10, 0, 0, 0],
    [1, 'A', 'Alfa', '2025-12-01', null, '2026-03-01', 0, 20, -20, 0, 0, 0],
    [1, 'B', 'Beta', '2026-03-05', '2025-12-01', '2025-12-01', 5, 5, 0, 0, 0, 0],
    [1, 'B', 'Beta', '2026-03-06', '2025-12-01', '2025-12-01', 30, 0, 30, 0, 7, -7],
    [2, 'C', 'Otra carga', '2026-03-01', null, '2026-03-01', 900, 0, 900, 0, 0, 0],
    [3, 'D', 'Fecha límite', '9999-12-31', null, '9999-12-31', 8, 0, 8, 0, 0, 0],
    [4, 'E', 'Saldo negativo', '2026-03-01', null, '2026-03-01', 0, 2, -7, 0, 0, 0],
] as $row) {
    $insert->execute($row);
}

$summary = resumenCobranzas($db, 1, 'PEN', '2026-03-01', '2026-04-01');
foreach (['documentos' => 4, 'deuda' => 140, 'favor' => 10, 'saldo_neto' => 130, 'sin_vencimiento' => 40, 'cargos' => 145, 'abonos' => 15] as $key => $expected) {
    if ((float) $summary[$key] !== (float) $expected) {
        throw new RuntimeException("Resultado incorrecto para $key.");
    }
}
if ((float) $summary['vencido'] + (float) $summary['por_vencer'] !== 100.0) {
    throw new RuntimeException('La deuda sin vencimiento no debe contarse como vencida ni no vencida.');
}
$clients = clientesConDeudaCobranzas($db, 1, 'PEN', '2026-03-01', '2026-04-01');
if (count($clients) !== 1 || $clients[0]['cliente_codigo'] !== 'A'
    || (float) $clients[0]['deuda'] !== 140.0 || (float) $clients[0]['sin_vencimiento'] !== 40.0
) {
    throw new RuntimeException('Clasificación de clientes incorrecta.');
}
$dollars = resumenCobranzas($db, 1, 'USD', '2026-03-01', '2026-04-01');
if ((float) $dollars['favor'] !== 7.0 || (float) $dollars['deuda'] !== 0.0) {
    throw new RuntimeException('El período debe calcularse por separado para cada moneda.');
}
$april = resumenCobranzas($db, 1, 'PEN', '2026-04-01', '2026-05-01');
if ((int) $april['documentos'] !== 0) {
    throw new RuntimeException('El límite final del período debe ser exclusivo.');
}
if (aniosCobranzas($db, 1, 'PEN') !== [2026, 2025] || aniosCobranzas($db, 1, 'USD') !== [2026]) {
    throw new RuntimeException('Los años deben corresponder a la carga y moneda seleccionadas.');
}
$annual = resumenCobranzas($db, 1, 'PEN', '2026-01-01', '2027-01-01');
$all = resumenCobranzas($db, 1, 'PEN');
if ((float) $annual['deuda'] !== 140.0 || (float) $annual['favor'] !== 10.0 || (float) $annual['saldo_neto'] !== 130.0
    || (float) $all['deuda'] !== 170.0 || (float) $all['favor'] !== 30.0 || (float) $all['saldo_neto'] !== 140.0
) {
    throw new RuntimeException('El resumen anual o sin filtro es incorrecto.');
}
$lastYear = resumenCobranzas($db, 3, 'PEN', '9999-01-01');
if (aniosCobranzas($db, 3, 'PEN') !== [9999] || (float) $lastYear['deuda'] !== 8.0) {
    throw new RuntimeException('No se incluyen correctamente los documentos del último año admitido.');
}
$negative = resumenCobranzas($db, 4, 'PEN', '2026-01-01', '2027-01-01');
if ((float) $negative['saldo_neto'] !== -7.0 || (float) $april['saldo_neto'] !== 0.0) {
    throw new RuntimeException('El saldo neto debe sumar los saldos originales, incluso si es negativo o no hay documentos.');
}

echo "Fechas y saldos de cobranzas: OK\n";
