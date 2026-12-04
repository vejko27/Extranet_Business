<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../database.php';
require __DIR__ . '/../cobranzas-datos.php';
require __DIR__ . '/../cobranzas-adjuntos.php';

$db = database();
$db->exec('CREATE TEMPORARY TABLE cobranzas_adjuntos (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(255) NOT NULL,
    tipo VARCHAR(10) NOT NULL,
    tamano INT UNSIGNED NOT NULL,
    contenido LONGBLOB NOT NULL,
    creado_por INT UNSIGNED NULL
)');
$db->exec('CREATE TEMPORARY TABLE cobranzas_observacion_adjuntos (
    observacion_id BIGINT UNSIGNED NOT NULL,
    adjunto_id BIGINT UNSIGNED NOT NULL
)');
$db->exec('CREATE TEMPORARY TABLE cobranzas_documentos (
    importacion_id BIGINT NOT NULL,
    cliente_codigo VARCHAR(100) NOT NULL,
    documento VARCHAR(150) NOT NULL
)');
$db->exec('CREATE TEMPORARY TABLE cobranzas_observaciones (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    cliente_codigo VARCHAR(100) NOT NULL,
    observacion VARCHAR(1000) NOT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    creado_por INT UNSIGNED NULL,
    editado_en DATETIME NULL,
    editado_por INT UNSIGNED NULL
)');
$insert = $db->prepare('INSERT INTO cobranzas_documentos (importacion_id, cliente_codigo, documento) VALUES (?, ?, ?)');
$insert->execute([1, 'A', 'F-1']);
$insert->execute([1, 'B', 'F-2']);
$insert->execute([2, 'C', 'F-3']);

if (agregarObservacionesCobranzas($db, 1, ['A', 'B', 'A'], '  Llamar el lunes  ', 7) !== 2) {
    throw new RuntimeException('Debe registrarse una observación por cliente distinto.');
}
$grouped = observacionesClientesCobranzas($db, ['A', 'B', 'C']);
if (count($grouped) !== 2 || $grouped['A'][0]['observacion'] !== 'Llamar el lunes' || isset($grouped['C'])) {
    throw new RuntimeException('Las observaciones deben guardarse recortadas y agrupadas por cliente.');
}

foreach ([[1, ['C'], 'x'], [1, ['A'], '   '], [1, ['A'], str_repeat('x', 1001)], [1, [], 'x']] as [$load, $clients, $text]) {
    $rejected = false;
    try {
        agregarObservacionesCobranzas($db, $load, $clients, $text, 7);
    } catch (InvalidArgumentException $exception) {
        $rejected = true;
    }
    if (!$rejected) {
        throw new RuntimeException('Debe rechazar observaciones vacías, largas o de clientes ajenos a la carga.');
    }
}
if ((int) $db->query('SELECT COUNT(*) FROM cobranzas_observaciones')->fetchColumn() !== 2) {
    throw new RuntimeException('Una solicitud rechazada no debe guardar observaciones.');
}

$email = adjuntoCobranzasValido('C:\\fakepath\\Correo seguimiento.eml', "From: a@b.pe\r\nSubject: Pago\r\n\r\nHola");
$pdf = adjuntoCobranzasValido('sustento.PDF', "%PDF-1.4\n");
agregarObservacionesCobranzas($db, 1, ['A', 'B'], 'Con sustento', 7, [$email, $pdf]);
$grouped = observacionesClientesCobranzas($db, ['A', 'B']);
$names = array_column($grouped['A'][0]['adjuntos'], 'nombre');
if ($names !== ['Correo seguimiento.eml', 'sustento.PDF'] || count($grouped['B'][0]['adjuntos']) !== 2) {
    throw new RuntimeException('Los adjuntos deben vincularse a la observación de cada cliente.');
}
if ((int) $db->query('SELECT COUNT(*) FROM cobranzas_adjuntos')->fetchColumn() !== 2) {
    throw new RuntimeException('Un adjunto compartido por varios clientes debe almacenarse una sola vez.');
}

foreach ([['virus.exe', 'MZ'], ['falso.pdf', 'texto'], ['falso.msg', 'From: x'], ['falso.eml', "\0\0binario"], ['vacio.eml', '']] as [$name, $content]) {
    $rejected = false;
    try {
        adjuntoCobranzasValido($name, $content);
    } catch (InvalidArgumentException $exception) {
        $rejected = true;
    }
    if (!$rejected) {
        throw new RuntimeException("Debe rechazar el adjunto $name.");
    }
}

$target = (int) $db->query("SELECT MIN(id) FROM cobranzas_observaciones WHERE observacion = 'Con sustento' AND cliente_codigo = 'A'")->fetchColumn();
editarObservacionCobranzas($db, $target, '  Nuevo texto ', 9);
if ($db->query("SELECT observacion FROM cobranzas_observaciones WHERE id = $target")->fetchColumn() !== 'Nuevo texto') {
    throw new RuntimeException('La edición debe guardar el texto recortado.');
}
foreach ([[$target, '  '], [$target, str_repeat('x', 1001)], [999999, 'x']] as [$oid, $text]) {
    $rejected = false;
    try {
        editarObservacionCobranzas($db, $oid, $text, 9);
    } catch (InvalidArgumentException $exception) {
        $rejected = true;
    }
    if (!$rejected) {
        throw new RuntimeException('Debe rechazar ediciones no válidas.');
    }
}
eliminarObservacionCobranzas($db, $target);
if ((int) $db->query('SELECT COUNT(*) FROM cobranzas_adjuntos')->fetchColumn() !== 2) {
    throw new RuntimeException('Un adjunto aún vinculado no debe borrarse.');
}
$targetB = (int) $db->query("SELECT id FROM cobranzas_observaciones WHERE observacion = 'Con sustento'")->fetchColumn();
eliminarObservacionCobranzas($db, $targetB);
if ((int) $db->query('SELECT COUNT(*) FROM cobranzas_adjuntos')->fetchColumn() !== 0
    || (int) $db->query('SELECT COUNT(*) FROM cobranzas_observacion_adjuntos')->fetchColumn() !== 0) {
    throw new RuntimeException('Los adjuntos huérfanos deben eliminarse.');
}

$mail = leerCorreoCobranzas("From: =?UTF-8?B?Sm9zw6k=?= <j@x.pe>\r\nSubject: Pago\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\nHola =C3=A9");
if (($mail['campos']['De'] ?? '') !== 'José <j@x.pe>' || $mail['cuerpo'] !== 'Hola é') {
    throw new RuntimeException('El lector de correo debe decodificar cabeceras y cuerpo.');
}

echo "Observaciones de cobranzas: OK\n";
