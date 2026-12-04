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
    documento VARCHAR(150) NOT NULL
)');
$db->exec("CREATE TEMPORARY TABLE cobranzas_estados_pago (
    cliente_codigo VARCHAR(100) NOT NULL,
    documento VARCHAR(150) NOT NULL,
    estado_pago ENUM('Pendiente', 'Pagado') NOT NULL DEFAULT 'Pendiente',
    pagado_en DATETIME NULL,
    pagado_por INT UNSIGNED NULL,
    PRIMARY KEY (cliente_codigo, documento)
)");
$insert = $db->prepare('INSERT INTO cobranzas_documentos (importacion_id, cliente_codigo, documento) VALUES (?, ?, ?)');
$insert->execute([1, '20123456789', 'F-001']);
$insert->execute([2, '20123456789', 'F-001']);
$insert->execute([2, '20123456789', 'F-002']);
$insert->execute([2, '20987654321', 'F-001']);

cambiarEstadoPagoCobranzas($db, 1, '20123456789', 'F-001', 'Pagado', 7);
$statement = $db->prepare('SELECT estado_pago, pagado_en, pagado_por FROM cobranzas_estados_pago WHERE cliente_codigo = ? AND documento = ?');
$statement->execute(['20123456789', 'F-001']);
$paid = $statement->fetch();
if ($paid === false || $paid['estado_pago'] !== 'Pagado' || $paid['pagado_en'] === null || (int) $paid['pagado_por'] !== 7) {
    throw new RuntimeException('Marcar un documento pagado debe guardar el estado, la fecha y el usuario.');
}

cambiarEstadoPagoCobranzas($db, 2, '20123456789', 'F-001', 'Pagado', 8);
$statement->execute(['20123456789', 'F-001']);
$preserved = $statement->fetch();
if ($preserved === false || $preserved['pagado_en'] !== $paid['pagado_en'] || (int) $preserved['pagado_por'] !== 7) {
    throw new RuntimeException('Volver a marcar un documento pagado no debe cambiar la fecha ni el usuario originales.');
}

cambiarEstadoPagoCobranzas($db, 2, '20123456789', 'F-001', 'Pendiente', 8);
$statement->execute(['20123456789', 'F-001']);
$pending = $statement->fetch();
if ($pending === false || $pending['estado_pago'] !== 'Pendiente' || $pending['pagado_en'] !== null || $pending['pagado_por'] !== null) {
    throw new RuntimeException('Volver a pendiente debe quitar la fecha y el usuario del pago.');
}

$statement->execute(['20987654321', 'F-001']);
if ($statement->fetch() !== false) {
    throw new RuntimeException('El estado de pago debe quedar aislado por cliente y documento.');
}

$rejectedMissingDocument = false;
try {
    cambiarEstadoPagoCobranzas($db, 2, '20123456789', 'F-404', 'Pagado', 7);
} catch (InvalidArgumentException $exception) {
    $rejectedMissingDocument = $exception->getMessage() === 'El documento no pertenece a la carga seleccionada.';
}
if (!$rejectedMissingDocument) {
    throw new RuntimeException('No debe cambiarse el estado de un documento ajeno a la carga seleccionada.');
}

echo "Estados de pago de cobranzas: OK\n";
