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
    documento VARCHAR(150) NULL,
    orden VARCHAR(150) NULL,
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
$insert = $db->prepare('INSERT INTO cobranzas_documentos
    (importacion_id, cliente_codigo, cliente_nombre, emision, vencimiento_documento, vencimiento,
     cargo_pen, abono_pen, saldo_pen, cargo_usd, abono_usd, saldo_usd)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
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
    [5, 'F', 'Cliente ficticio', '2020-01-01', '2020-02-01', '2020-02-01', 2773, 0, 2773, 0, 0, 0],
    [5, 'F', 'Cliente ficticio', '2024-01-01', '2024-02-01', '2024-02-01', 0, 7.48, -7.48, 0, 0, 0],
    [5, 'F', 'Cliente ficticio', '2026-01-01', '2026-02-01', '2026-02-01', 4932.40, 0, 4932.40, 0, 0, 0],
    [5, 'G', 'Otro cliente', '2026-01-01', '2026-02-01', '2026-02-01', 100, 0, 100, 0, 0, 0],
] as $row) {
    $insert->execute($row);
}
$db->exec("UPDATE cobranzas_documentos SET documento = 'DOC-UNICO', orden = 'ORD-UNICA'
    WHERE importacion_id = 5 AND cliente_codigo = 'F' AND emision = '2026-01-01'");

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

$filtered = resumenCobranzas($db, 5, 'PEN', null, null, 'Cliente ficticio');
$filteredYear = resumenCobranzas($db, 5, 'PEN', '2026-01-01', '2027-01-01', 'F');
$filteredFavor = resumenCobranzas($db, 5, 'PEN', null, null, 'F', 'favor');
$filteredDocument = resumenCobranzas($db, 5, 'PEN', null, null, 'DOC-UNICO');
$filteredOrder = resumenCobranzas($db, 5, 'PEN', null, null, 'ORD-UNICA');
$filteredUsd = resumenCobranzas($db, 1, 'USD', null, null, 'Beta', 'favor');
$notFound = resumenCobranzas($db, 5, 'PEN', null, null, 'no existe');
if ((float) $filtered['saldo_neto'] !== 7697.92 || (float) $filtered['deuda'] !== 7705.40
    || (float) $filtered['favor'] !== 7.48 || (int) $filtered['documentos'] !== 3
    || (float) $filteredYear['saldo_neto'] !== 4932.40 || (int) $filteredYear['documentos'] !== 1
    || (float) $filteredFavor['saldo_neto'] !== -7.48 || (int) $filteredFavor['documentos'] !== 1
    || (float) $filteredDocument['saldo_neto'] !== 4932.40 || (float) $filteredOrder['saldo_neto'] !== 4932.40
    || (float) $filteredUsd['saldo_neto'] !== -7.0 || (int) $filteredUsd['documentos'] !== 1
    || (float) $notFound['saldo_neto'] !== 0.0 || (int) $notFound['documentos'] !== 0
) {
    throw new RuntimeException('El resumen no respeta los filtros de cliente, año y estado.');
}

[$bothCurrencyWhere, $bothCurrencyParams] = filtrosDocumentosTodasMonedasCobranzas(1, '2026-01-01', '2027-01-01', '', 'favor');
$bothCurrencyStatement = $db->prepare("SELECT COUNT(*) FROM cobranzas_documentos WHERE $bothCurrencyWhere");
$bothCurrencyStatement->execute($bothCurrencyParams);
if ((int) $bothCurrencyStatement->fetchColumn() !== 2) {
    throw new RuntimeException('El filtro de ambas monedas debe incluir los documentos que califican en PEN o USD.');
}
[$bothCurrencySearchWhere, $bothCurrencySearchParams] = filtrosDocumentosTodasMonedasCobranzas(1, null, null, 'Beta', 'favor');
$bothCurrencySearchStatement = $db->prepare("SELECT COUNT(*) FROM cobranzas_documentos WHERE $bothCurrencySearchWhere");
$bothCurrencySearchStatement->execute($bothCurrencySearchParams);
if ((int) $bothCurrencySearchStatement->fetchColumn() !== 1) {
    throw new RuntimeException('La búsqueda debe respetarse al combinar los filtros de ambas monedas.');
}

$db->exec("INSERT INTO cobranzas_documentos
    (importacion_id, cliente_codigo, cliente_nombre, emision, vencimiento_documento, vencimiento,
     cargo_pen, abono_pen, saldo_pen, cargo_usd, abono_usd, saldo_usd)
    VALUES
    (9, 'A', 'Detalle A', CURDATE(), DATE_SUB(CURDATE(), INTERVAL 1 DAY), CURDATE(), 100, 40, 60, 11, 1, 10),
    (9, 'A', 'Detalle A', CURDATE(), CURDATE(), CURDATE(), 20, 0, 20, 0, 0, 0),
    (9, 'A', 'Detalle A', CURDATE(), NULL, CURDATE(), 15, 0, 15, 0, 0, 0),
    (9, 'A', 'Detalle A', CURDATE(), CURDATE(), CURDATE(), 0, 10, -10, 0, 4, -4),
    (9, 'A', 'Detalle A', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 1 DAY), CURDATE(), 10, 10, 0, 0, 0, 0),
    (9, 'B', 'Detalle B', CURDATE(), CURDATE(), CURDATE(), 1000, 0, 1000, 0, 0, 0)");
$detailSummary = resumenCobranzas($db, 9, 'PEN', null, null, 'Detalle A');
foreach ([
    'cargos' => ['cargo_pen', 4],
    'abonos' => ['abono_pen', 3],
    'saldo_neto' => ['saldo_pen', 4],
    'vencido' => ['saldo_pen', 1],
    'por_vencer' => ['saldo_pen', 1],
    'sin_vencimiento' => ['saldo_pen', 1],
] as $detail => [$column, $expectedCount]) {
    [$detailWhere, $detailParams] = filtrosDetalleCobranzas(9, 'PEN', null, null, 'Detalle A', 'todos', $detail);
    $detailStatement = $db->prepare("SELECT COUNT(*) AS documentos, COALESCE(SUM($column), 0) AS importe FROM cobranzas_documentos WHERE $detailWhere");
    $detailStatement->execute($detailParams);
    $detailResult = $detailStatement->fetch();
    if ((int) $detailResult['documentos'] !== $expectedCount
        || (float) $detailResult['importe'] !== (float) $detailSummary[$detail]
    ) {
        throw new RuntimeException("El detalle de $detail debe coincidir con el importe y los documentos de la tarjeta.");
    }
}
[$usdWhere, $usdParams] = filtrosDetalleCobranzas(9, 'USD', null, null, 'Detalle A', 'todos', 'saldo_neto');
$usdStatement = $db->prepare("SELECT COUNT(*) AS documentos, SUM(saldo_usd) AS importe FROM cobranzas_documentos WHERE $usdWhere");
$usdStatement->execute($usdParams);
$usdDetail = $usdStatement->fetch();
[$favorWhere, $favorParams] = filtrosDetalleCobranzas(9, 'PEN', null, null, 'Detalle A', 'favor', 'abonos');
$favorStatement = $db->prepare("SELECT COUNT(*) AS documentos, SUM(abono_pen) AS importe FROM cobranzas_documentos WHERE $favorWhere");
$favorStatement->execute($favorParams);
$favorDetail = $favorStatement->fetch();
if ((int) $usdDetail['documentos'] !== 2 || (float) $usdDetail['importe'] !== 6.0
    || (int) $favorDetail['documentos'] !== 1 || (float) $favorDetail['importe'] !== 10.0
) {
    throw new RuntimeException('El detalle debe respetar la moneda y el estado seleccionados.');
}
try {
    filtrosDetalleCobranzas(9, 'PEN', null, null, '', 'todos', 'invalido');
    throw new RuntimeException('Debe rechazarse un detalle inválido.');
} catch (InvalidArgumentException $exception) {
    // El detalle debe validarse antes de construir la consulta.
}

$insert->execute([7, 'A', 'Cliente A', '2026-03-01', '2026-03-15', '2026-03-15', 100, 0, 100, 0, 5, -5]);
$insert->execute([7, 'AA', 'Cliente AA', '2026-03-01', '2026-03-15', '2026-03-15', 300, 0, 300, 50, 0, 50]);
$insert->execute([7, 'A', 'Cliente A', '2026-04-01', '2026-04-15', '2026-04-15', 20, 0, 20, 0, 0, 0]);
$clientOptions = clientesCobranzas($db, 7);
$clientPen = resumenCobranzas($db, 7, 'PEN', '2026-03-01', '2026-04-01', '', 'todos', 'A');
$clientUsd = resumenCobranzas($db, 7, 'USD', '2026-03-01', '2026-04-01', '', 'todos', 'A');
$clientRows = clientesConDeudaCobranzas($db, 7, 'PEN', '2026-03-01', '2026-04-01', 'A');
$clientAnnual = resumenCobranzas($db, 7, 'PEN', '2026-01-01', '2027-01-01', '', 'todos', 'A');
if (count($clientOptions) !== 2 || (float) $clientPen['deuda'] !== 100.0
    || (float) $clientUsd['favor'] !== 5.0 || (float) $clientUsd['deuda'] !== 0.0
    || count($clientRows) !== 1 || $clientRows[0]['cliente_codigo'] !== 'A'
    || (float) $clientAnnual['deuda'] !== 120.0
) {
    throw new RuntimeException('El filtro de cliente debe usar el código exacto en ambas monedas y períodos.');
}

$db->exec("UPDATE cobranzas_documentos SET documento = CASE
    WHEN cliente_codigo = 'AA' THEN 'F-AA'
    WHEN emision = '2026-04-01' THEN 'F-ABRIL'
    ELSE 'F-A' END WHERE importacion_id = 7");
$insert->execute([7, 'A', 'Cliente A', '2026-03-02', '2026-03-15', '2026-03-15', 0, 3, -3, 0, 0, 0]);
$db->exec("UPDATE cobranzas_documentos SET documento = 'C-ABONO' WHERE importacion_id = 7 AND emision = '2026-03-02'");
$marchClients = clientesConDeudaCobranzas($db, 7, 'PEN', '2026-03-01', '2026-04-01');
$marchDocuments = documentosClientesConDeudaCobranzas($db, 7, 'PEN', '2026-03-01', '2026-04-01', $marchClients);
foreach ($marchClients as $index => $client) {
    $expectedDocument = $client['cliente_codigo'] === 'A' ? 'F-A' : 'F-AA';
    if ($marchDocuments[$index] !== [$expectedDocument]) {
        throw new RuntimeException('Los documentos deben coincidir con el cliente, período y saldos positivos.');
    }
}
$dollarClients = clientesConDeudaCobranzas($db, 7, 'USD', '2026-03-01', '2026-04-01');
$dollarDocuments = documentosClientesConDeudaCobranzas($db, 7, 'USD', '2026-03-01', '2026-04-01', $dollarClients);
if (count($dollarClients) !== 1 || $dollarClients[0]['cliente_codigo'] !== 'AA'
    || $dollarDocuments[0] !== ['F-AA']
    || documentosClientesConDeudaCobranzas($db, 7, 'PEN', '2026-03-01', '2026-04-01', []) !== []
) {
    throw new RuntimeException('Los documentos deben corresponder a la moneda y a los clientes visibles.');
}

foreach ([
    [8, 'A', 'Cliente A', '2023-02-01', '2024-03-05', '2024-03-05', 10, 0, 10, 0, 0, 0],
    [8, 'A', 'Cliente A', '2025-03-01', '2025-03-10', '2025-03-10', 20, 0, 20, 5, 0, 5],
    [8, 'A', 'Cliente A', '2025-04-01', '2025-04-10', '2025-04-10', 40, 0, 40, 7, 0, 7],
    [8, 'A', 'Cliente A', '2024-03-06', '2024-04-10', '2024-04-10', 0, 4, -4, 0, 2, -2],
    [8, 'B', 'Cliente B', '2022-03-01', '2022-03-10', '2022-03-10', 8, 0, 8, 0, 0, 0],
] as $row) {
    $insert->execute($row);
}
$db->exec("UPDATE cobranzas_documentos SET documento = CONCAT('F-', emision) WHERE importacion_id = 8");
$allYears = resumenCobranzas($db, 8, 'PEN');
$allMarch = resumenCobranzas($db, 8, 'PEN', null, null, '', 'todos', null, 3);
$clientMarch = resumenCobranzas($db, 8, 'PEN', null, null, '', 'todos', 'A', 3);
$dollarMarch = resumenCobranzas($db, 8, 'USD', null, null, '', 'todos', null, 3);
$allYearsClients = clientesConDeudaCobranzas($db, 8, 'PEN', null, null, 'A');
$allYearsDocuments = documentosClientesConDeudaCobranzas($db, 8, 'PEN', null, null, $allYearsClients);
$dollarMarchClients = clientesConDeudaCobranzas($db, 8, 'USD', null, null, 'A', 3);
$dollarMarchDocuments = documentosClientesConDeudaCobranzas($db, 8, 'USD', null, null, $dollarMarchClients, 3);
$marchAllYearsClients = clientesConDeudaCobranzas($db, 8, 'PEN', null, null, null, 3);
$marchAllYearsDocuments = documentosClientesConDeudaCobranzas($db, 8, 'PEN', null, null, $marchAllYearsClients, 3);
$documentsByClient = [];
foreach ($marchAllYearsClients as $index => $client) {
    $documentsByClient[$client['cliente_codigo']] = $marchAllYearsDocuments[$index];
}
if ((float) $allYears['deuda'] !== 78.0 || (float) $allMarch['deuda'] !== 38.0
    || (float) $allMarch['favor'] !== 4.0 || (float) $clientMarch['deuda'] !== 30.0
    || (float) $dollarMarch['deuda'] !== 5.0 || (float) $dollarMarch['favor'] !== 2.0
    || count($allYearsClients) !== 1 || (float) $allYearsClients[0]['deuda'] !== 70.0
    || $allYearsDocuments[0] !== ['F-2023-02-01', 'F-2025-03-01', 'F-2025-04-01']
    || count($dollarMarchClients) !== 1 || $dollarMarchDocuments[0] !== ['F-2025-03-01']
    || count($marchAllYearsClients) !== 2
    || ($documentsByClient['A'] ?? null) !== ['F-2023-02-01', 'F-2025-03-01']
    || ($documentsByClient['B'] ?? null) !== ['F-2022-03-01']
) {
    throw new RuntimeException('Todos los años y el mes seleccionado deben coincidir en resúmenes, clientes y documentos.');
}

$db->exec("INSERT INTO cobranzas_documentos
    (importacion_id, cliente_codigo, cliente_nombre, emision, vencimiento_documento, vencimiento,
     cargo_pen, abono_pen, saldo_pen, cargo_usd, abono_usd, saldo_usd)
    SELECT 6, 'H', 'Antigüedad', CURDATE(), DATE_SUB(CURDATE(), INTERVAL dias DAY), CURDATE(), monto, 0, monto, 0, 0, 0
    FROM (SELECT 0 AS dias, 1 AS monto UNION ALL SELECT 30, 2 UNION ALL SELECT 31, 4
          UNION ALL SELECT 60, 8 UNION ALL SELECT 61, 16 UNION ALL SELECT 90, 32
          UNION ALL SELECT 91, 64 UNION ALL SELECT 180, 128 UNION ALL SELECT 181, 256) AS rangos");
$aging = resumenCobranzas($db, 6, 'PEN');
foreach (['por_vencer' => 1, 'atraso_1_30' => 2, 'atraso_31_60' => 12, 'atraso_61_90' => 48, 'atraso_91_180' => 192, 'atraso_mas_180' => 256, 'atraso_mas_90' => 448] as $key => $expected) {
    if ((float) $aging[$key] !== (float) $expected) {
        throw new RuntimeException("Rango de antigüedad incorrecto para $key.");
    }
}

echo "Fechas y saldos de cobranzas: OK\n";
