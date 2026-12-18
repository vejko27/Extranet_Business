<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../lector-pdf-funciones.php';

$cases = [
    ["Movimientos\nFecha operación importe\n12/03/2026", 'Movimientos_bancarios.pdf'],
    ["Movimientos\nFecha operación importe\nPeríodo: 01/03/2026 al 31/03/2026", 'Movimientos_bancarios_2026-03.pdf'],
    ["Movimientos\nFecha operación importe\nDesde 25/03/2026 hasta 05/04/2026", 'Movimientos_bancarios_2026-03-25_a_2026-04-05.pdf'],
    ["Movimientos\nFecha operación importe\nPeríodo: 31/02/2026 al 05/03/2026", 'Movimientos_bancarios.pdf'],
    ["Movimientos\nFecha operación importe\nDesde 05/04/2026 hasta 25/03/2026", 'Movimientos_bancarios.pdf'],
    ["Movimientos de almacén\nFecha de entrega", ''],
    ['Factura F001-123456', 'Factura_F001-123456.pdf'],
    ['Factura FOO1-123456', 'Factura.pdf'],
    ['Reporte de ocurrencias', 'Reporte_de_ocurrencias.pdf'],
];
foreach ($cases as [$text, $expected]) {
    if (sugerirNombrePdf($text)['nombre'] !== $expected) {
        throw new RuntimeException('Propuesta incorrecta para el caso de prueba.');
    }
}

$ocrCases = [
    ['Factura FOO1-123456', 'Factura_F001-123456.pdf'],
    ['Boleta BOO1-1O2345', 'Boleta_B001-102345.pdf'],
    ['Factura BOO1-123456', 'Factura.pdf'],
];
foreach ($ocrCases as [$text, $expected]) {
    if (sugerirNombrePdf(normalizarNumerosOcrPdf($text))['nombre'] !== $expected) {
        throw new RuntimeException('Normalización OCR incorrecta para el caso de prueba.');
    }
}

echo "Pruebas del lector PDF correctas.\n";
