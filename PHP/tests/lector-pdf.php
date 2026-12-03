<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../lector-pdf-funciones.php';

$cases = [
    ['FACTURA ELECTRÓNICA F001-00222', 'Factura_F001-00222.pdf'],
    ['Boleta b003 – 0012345', 'Boleta_B003-0012345.pdf'],
    ['Guía de remisión', 'Guia_de_remision.pdf'],
    ['FACTURA sin número', 'Factura.pdf'],
    ['Documento sin datos identificables', ''],
    ['F001-22', ''],
    ["Reporte de Ocurrencias\nTrabajador: Ejemplo Fecha: 07/10/2026 | N': 02", 'Reporte_de_ocurrencias_2026-10-07_N02.pdf'],
    ["Reporte de ocurrencias\nFecha: 31/02/2026 | N°: 02", 'Reporte_de_ocurrencias.pdf'],
    ["Reporte de ocurrencias\nFecha: 01/01/2025\nN°: 02", 'Reporte_de_ocurrencias.pdf'],
    ['Asunto: Solicitud de vacaciones', 'Solicitud_de_vacaciones.pdf'],
    ["Asunto:\nTexto siguiente", ''],
];
foreach ($cases as [$text, $expected]) {
    $actual = sugerirNombrePdf($text);
    if ($actual['nombre'] !== $expected) {
        throw new RuntimeException('Nombre sugerido incorrecto para: ' . $text);
    }
}
echo "Lector de PDF: OK\n";
