<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../database.php';
require __DIR__ . '/../cobranzas-datos.php';

$db = database();
$db->exec("CREATE TEMPORARY TABLE cobranzas_documentos (
    importacion_id INT NOT NULL,
    cliente_codigo VARCHAR(100) NOT NULL,
    cliente_nombre VARCHAR(255) NOT NULL,
    documento VARCHAR(150) NOT NULL,
    orden VARCHAR(150) NOT NULL DEFAULT '',
    emision DATE NOT NULL,
    vencimiento_documento DATE NULL,
    cargo_pen DECIMAL(18,2) NOT NULL,
    abono_pen DECIMAL(18,2) NOT NULL,
    saldo_pen DECIMAL(18,2) NOT NULL,
    cargo_usd DECIMAL(18,2) NOT NULL,
    abono_usd DECIMAL(18,2) NOT NULL,
    saldo_usd DECIMAL(18,2) NOT NULL
) ENGINE=InnoDB");
$db->exec("CREATE TEMPORARY TABLE cobranzas_estados_pago (
    cliente_codigo VARCHAR(100) NOT NULL,
    documento VARCHAR(150) NOT NULL,
    estado_pago ENUM('Pendiente', 'Pagado') NOT NULL DEFAULT 'Pendiente',
    PRIMARY KEY (cliente_codigo, documento)
) ENGINE=InnoDB");
$db->exec("INSERT INTO cobranzas_documentos VALUES
    (1, 'CLI-1', 'Cliente Uno', 'DOC-1', '', '2026-01-01', '2099-12-31', 100, 0, 100, 0, 0, 0),
    (1, 'CLI-1', 'Cliente Uno', 'DOC-2', '', '2026-01-02', '2099-12-31', 40, 0, 40, 0, 0, 0),
    (1, 'CLI-1', 'Cliente Uno', 'NC-1', '', '2026-01-03', '2099-12-31', 0, 10, -10, 0, 0, 0)");
$db->exec("INSERT INTO cobranzas_estados_pago VALUES ('CLI-1', 'DOC-2', 'Pagado')");

function assertCobranzas(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$summary = resumenCobranzas($db, 1, 'PEN');
assertCobranzas((float) $summary['cargos'] === 100.0, 'Los cargos originales no descontaron el documento pagado.');
assertCobranzas((float) $summary['saldo_neto'] === 100.0, 'El saldo positivo incluyó pagos o descontó saldos a favor.');
assertCobranzas((float) $summary['deuda'] === 100.0, 'El total de deuda no refleja los documentos pendientes.');

$clients = clientesConDeudaCobranzas($db, 1, 'PEN', null, null);
assertCobranzas(count($clients) === 1 && (int) $clients[0]['documentos'] === 1, 'El resumen por cliente incluyó el documento pagado.');
assertCobranzas((float) $clients[0]['deuda'] === 100.0, 'La deuda por cliente no refleja el pendiente real.');
assertCobranzas(documentosClientesConDeudaCobranzas($db, 1, 'PEN', null, null, $clients) === [['DOC-1']], 'El detalle por cliente incluyó un documento pagado.');

$db->exec("INSERT INTO cobranzas_estados_pago VALUES ('CLI-1', 'DOC-1', 'Pagado')");
$summary = resumenCobranzas($db, 1, 'PEN');
assertCobranzas((float) $summary['cargos'] === 0.0, 'Los cargos originales no llegaron a cero al marcar todos los documentos como pagados.');
assertCobranzas((float) $summary['saldo_neto'] === 0.0, 'El saldo positivo no llegó a cero al pagar todos los documentos.');
assertCobranzas(clientesConDeudaCobranzas($db, 1, 'PEN', null, null) === [], 'Se mostraron clientes sin documentos pendientes.');

$db->exec("UPDATE cobranzas_estados_pago SET estado_pago = 'Pendiente' WHERE documento = 'DOC-1'");
$summary = resumenCobranzas($db, 1, 'PEN');
assertCobranzas((float) $summary['cargos'] === 100.0, 'Los cargos originales no se restauraron al desmarcar el pago.');
assertCobranzas((float) $summary['saldo_neto'] === 100.0, 'El saldo positivo no se restauró al desmarcar el pago.');

$db->exec("INSERT INTO cobranzas_documentos VALUES
    (2, 'Z-1', 'Zulu', 'USD-1', '', CURDATE(), CURDATE(), 0, 0, 0, 50, 0, 50),
    (2, 'A-1', 'Águila', 'PEN-1', '', CURDATE(), DATE_SUB(CURDATE(), INTERVAL 1 DAY), 100, 0, 100, 0, 0, 0),
    (2, 'A-1', 'Águila', 'USD-2', '', CURDATE(), NULL, 0, 0, 0, 30, 0, 30),
    (2, 'A-1', 'Águila SAC', 'PEN-2', '', CURDATE(), CURDATE(), 20, 0, 20, 0, 0, 0),
    (2, 'B-1', 'Beta', 'AMBAS-1', '', CURDATE(), DATE_SUB(CURDATE(), INTERVAL 1 DAY), 40, 0, 40, 10, 0, 10),
    (2, 'A-1', 'Águila', 'NC-2', '', CURDATE(), NULL, 0, 90, -90, 0, 80, -80),
    (2, 'A-1', 'Águila', 'PAGADO-1', '', CURDATE(), NULL, 500, 0, 500, 500, 0, 500),
    (2, 'SIN-DEUDA', 'Sin deuda', 'NC-3', '', CURDATE(), NULL, 0, 10, -10, 0, 0, 0)");
$db->exec("INSERT INTO cobranzas_estados_pago VALUES ('A-1', 'PAGADO-1', 'Pagado')");
assertCobranzas((float) resumenCobranzas($db, 2, 'PEN')['saldo_neto'] === 160.0
    && (float) resumenCobranzas($db, 2, 'USD')['saldo_neto'] === 90.0,
    'El saldo positivo no excluyó pagos y saldos a favor por moneda.');
foreach (['PEN' => ['PEN-1', 'PEN-2', 'AMBAS-1'], 'USD' => ['USD-1', 'USD-2', 'AMBAS-1']] as $currency => $expected) {
    [$where, $params] = filtrosDetalleCobranzas(2, $currency, null, null, '', 'todos', 'saldo_neto');
    $detail = $db->prepare("SELECT documento FROM cobranzas_documentos WHERE $where ORDER BY documento");
    $detail->execute($params);
    $actual = $detail->fetchAll(PDO::FETCH_COLUMN);
    sort($expected);
    assertCobranzas($actual === $expected, 'El detalle del saldo positivo incluyó pagos o saldos no positivos en ' . $currency . '.');
}
$clients = clientesConDeudaUnificadaCobranzas($db, 2, null, null);
assertCobranzas(array_column($clients, 'cliente_codigo') === ['A-1', 'B-1', 'Z-1'], 'El listado unificado no está ordenado alfabéticamente o repite clientes.');
$aguila = $clients[0];
assertCobranzas((float) $aguila['vencido_pen'] === 100.0 && (float) $aguila['por_vencer_pen'] === 20.0
    && (float) $aguila['sin_vencimiento_pen'] === 0.0 && (float) $aguila['deuda_pen'] === 120.0,
    'Los conceptos en soles no excluyeron pagos o compensaron saldos a favor.');
assertCobranzas((float) $aguila['vencido_usd'] === 0.0 && (float) $aguila['por_vencer_usd'] === 0.0
    && (float) $aguila['sin_vencimiento_usd'] === 30.0 && (float) $aguila['deuda_usd'] === 30.0,
    'Los conceptos en dólares se mezclaron con los importes en soles.');
assertCobranzas((int) $clients[1]['documentos'] === 1 && (float) $clients[2]['por_vencer_usd'] === 50.0
    && (float) $clients[2]['deuda_pen'] === 0.0, 'El documento en ambas monedas se duplicó o se omitió un cliente con deuda solo en dólares.');
assertCobranzas(documentosClientesConDeudaCobranzas($db, 2, 'TODOS', null, null, $clients)
    === [['PEN-1', 'PEN-2', 'USD-2'], ['AMBAS-1'], ['USD-1']], 'Los documentos no coinciden con la deuda unificada.');
$filtered = clientesConDeudaUnificadaCobranzas($db, 2, null, null, null, null, 'guila');
assertCobranzas(count($filtered) === 1 && (float) $filtered[0]['deuda_pen'] === 120.0, 'La búsqueda por nombre perdió importes del mismo cliente.');
assertCobranzas(array_column(clientesConDeudaUnificadaCobranzas($db, 2, null, null, null, null, 'Z-1'), 'cliente_codigo') === ['Z-1'], 'La búsqueda por código no funciona.');
assertCobranzas(clientesConDeudaUnificadaCobranzas($db, 2, null, null, 'B-1', null, 'Zulu') === [], 'La búsqueda no respeta el cliente seleccionado.');
assertCobranzas(clientesConDeudaUnificadaCobranzas($db, 999, null, null) === [], 'El listado mezcló cargas.');

$db->exec("INSERT INTO cobranzas_documentos VALUES
    (3, 'PERIODO', 'Período', 'ENERO', '', '2026-01-03', '2026-01-15', 10, 0, 10, 5, 0, 5),
    (3, 'PERIODO', 'Período', 'SIN-FECHA', '', '2026-01-10', NULL, 20, 0, 20, 0, 0, 0),
    (3, 'PERIODO', 'Período', 'FEBRERO', '', '2026-01-10', '2026-02-01', 80, 0, 80, 0, 0, 0)");
$periodClients = clientesConDeudaUnificadaCobranzas($db, 3, '2026-01-01', '2026-02-01');
assertCobranzas(count($periodClients) === 1 && (float) $periodClients[0]['deuda_pen'] === 30.0
    && (float) $periodClients[0]['deuda_usd'] === 5.0, 'El listado no respeta el período por vencimiento o emisión.');
assertCobranzas(documentosClientesConDeudaCobranzas($db, 3, 'TODOS', '2026-01-01', '2026-02-01', $periodClients)
    === [['ENERO', 'SIN-FECHA']], 'Los documentos unificados no respetan el período.');
assertCobranzas(clientesConDeudaUnificadaCobranzas($db, 3, null, null, null, 1) === $periodClients, 'El filtro de mes en todos los años no coincide con los documentos del período.');

echo "Pruebas de pagos de cobranzas correctas.\n";
