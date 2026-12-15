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
assertCobranzas((float) $summary['saldo_neto'] === 90.0, 'El saldo total no descontó el saldo del documento pagado.');
assertCobranzas((float) $summary['deuda'] === 100.0, 'El total de deuda no refleja los documentos pendientes.');

$clients = clientesConDeudaCobranzas($db, 1, 'PEN', null, null);
assertCobranzas(count($clients) === 1 && (int) $clients[0]['documentos'] === 1, 'El resumen por cliente incluyó el documento pagado.');
assertCobranzas((float) $clients[0]['deuda'] === 100.0, 'La deuda por cliente no refleja el pendiente real.');
assertCobranzas(documentosClientesConDeudaCobranzas($db, 1, 'PEN', null, null, $clients) === [['DOC-1']], 'El detalle por cliente incluyó un documento pagado.');

$db->exec("INSERT INTO cobranzas_estados_pago VALUES ('CLI-1', 'DOC-1', 'Pagado')");
$summary = resumenCobranzas($db, 1, 'PEN');
assertCobranzas((float) $summary['cargos'] === 0.0, 'Los cargos originales no llegaron a cero al marcar todos los documentos como pagados.');
assertCobranzas((float) $summary['saldo_neto'] === -10.0, 'El saldo total no restó los saldos de todos los documentos pagados.');
assertCobranzas(clientesConDeudaCobranzas($db, 1, 'PEN', null, null) === [], 'Se mostraron clientes sin documentos pendientes.');

$db->exec("UPDATE cobranzas_estados_pago SET estado_pago = 'Pendiente' WHERE documento = 'DOC-1'");
$summary = resumenCobranzas($db, 1, 'PEN');
assertCobranzas((float) $summary['cargos'] === 100.0, 'Los cargos originales no se restauraron al desmarcar el pago.');
assertCobranzas((float) $summary['saldo_neto'] === 90.0, 'El saldo total no se restauró al desmarcar el pago.');

echo "Pruebas de pagos de cobranzas correctas.\n";
