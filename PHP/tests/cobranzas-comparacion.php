<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../database.php';
require __DIR__ . '/../cobranzas-importar.php';
require __DIR__ . '/../cobranzas-comparacion.php';

$row = static function (int $number, string $client, string $document, string $order, string $cargo, string $abono, string $saldo): array {
    return [$number, $client, 'Cliente ' . $client, '2026-01-01', null, '2026-02-01', null, '2026-02-01', $document, $order, '', '', '', '', null, $cargo, $abono, $saldo, '0.00', '0.00', '0.00'];
};
$before = [
    $row(1, 'A', 'F1', 'O1', '100.00', '10.00', '90.00'),
    $row(2, 'A', 'F1', 'O2', '20.00', '0.00', '20.00'),
    $row(3, 'A', 'F2', '', '10.00', '0.00', '10.00'),
    $row(4, 'A', 'C1', '', '0.00', '4.00', '-4.00'),
];
$after = [
    $row(3, 'A', 'F1', 'O2', '20.00', '0.00', '20.00'),
    $row(1, 'A', 'F1', 'O1', '100.00', '30.00', '70.00'),
    $row(2, 'B', 'F1', '', '15.00', '0.00', '15.00'),
];
$changes = compararCobranzas($before, $after);
if (count($changes['modificados']) !== 1 || count($changes['nuevos']) !== 1
    || count($changes['ausentes']) !== 2 || count($changes['clientes_nuevos']) !== 1
    || $changes['modificados'][0]['antes']['importes'][2] !== 11000
    || $changes['modificados'][0]['despues']['importes'][2] !== 9000
) {
    throw new RuntimeException('La comparación debe agrupar partidas por cliente y documento, sin mezclar clientes.');
}
$reordered = compararCobranzas($before, array_reverse($before));
if ($reordered['sin_cambio'] !== 3 || $reordered['modificados']) {
    throw new RuntimeException('El orden de filas no debe producir cambios ficticios.');
}

$db = database();
$db->exec('CREATE TEMPORARY TABLE cobranzas_importaciones (id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, archivo VARCHAR(255), huella CHAR(64) UNIQUE, desde DATE, hasta DATE, registros INT, usuario_id INT)');
$db->exec('CREATE TEMPORARY TABLE cobranzas_documentos (importacion_id BIGINT, fila INT, cliente_codigo VARCHAR(100), cliente_nombre VARCHAR(255), emision DATE, recepcion DATE NULL, vencimiento_documento DATE NULL, eta DATE NULL, vencimiento DATE, documento VARCHAR(150), orden VARCHAR(150), master VARCHAR(150), house VARCHAR(150), orden_compra VARCHAR(255), referencia VARCHAR(255), tipo_cambio DECIMAL(12,4) NULL, cargo_pen DECIMAL(18,2), abono_pen DECIMAL(18,2), saldo_pen DECIMAL(18,2), cargo_usd DECIMAL(18,2), abono_usd DECIMAL(18,2), saldo_usd DECIMAL(18,2))');
$db->exec("INSERT INTO cobranzas_importaciones (archivo, huella, desde, hasta, registros, usuario_id) VALUES ('anterior.xls', 'anterior', '2020-01-01', '2026-01-01', 1, 1)");
$prepared = ['archivo' => 'nuevo.xls', 'huella' => 'nuevo', 'desde' => '2020-01-01', 'hasta' => '2026-02-01', 'filas' => $after, 'base' => 1];
$id = aplicarCobranzas($db, $prepared, 1);
if ($id !== 2 || (int) $db->query('SELECT COUNT(*) FROM cobranzas_importaciones')->fetchColumn() !== 2
    || count(filasCargaCobranzas($db, $id)) !== count($after)
) {
    throw new RuntimeException('La aplicación debe conservar la carga anterior y registrar todas las filas nuevas.');
}
$savedComparison = compararCobranzas($after, filasCargaCobranzas($db, $id));
if ($savedComparison['modificados'] || $savedComparison['nuevos'] || $savedComparison['ausentes']) {
    throw new RuntimeException('Guardar y volver a leer la misma carga no debe crear diferencias.');
}
$narrow = $prepared;
$narrow['base'] = 2;
$narrow['huella'] = 'rango';
$narrow['desde'] = '2021-01-01';
try {
    aplicarCobranzas($db, $narrow, 1);
    throw new RuntimeException('No debe aplicarse un rango que excluya parte de la carga anterior.');
} catch (InvalidArgumentException $exception) {
    if ((int) $db->query('SELECT COUNT(*) FROM cobranzas_importaciones')->fetchColumn() !== 2) {
        throw new RuntimeException('Un rango incompleto no debe modificar las cargas.');
    }
}
$prepared['huella'] = 'otro';
try {
    aplicarCobranzas($db, $prepared, 1);
    throw new RuntimeException('No debe aplicarse una revisión basada en una carga anterior.');
} catch (InvalidArgumentException $exception) {
    if ((int) $db->query('SELECT COUNT(*) FROM cobranzas_importaciones')->fetchColumn() !== 2) {
        throw new RuntimeException('Una revisión obsoleta no debe modificar las cargas.');
    }
}
echo "Comparación de cobranzas: OK\n";
