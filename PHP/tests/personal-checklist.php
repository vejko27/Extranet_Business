<?php
declare(strict_types=1);

require dirname(__DIR__) . '/personal-checklist.php';

$today = new DateTimeImmutable('2026-12-01');
$cases = [
    [false, false, '2026-11-30', ['no-recibido', 'No marcado', null]],
    [true, true, '', ['no-vence', 'No vence', null]],
    [true, false, '', ['pendiente', 'Fecha pendiente', null]],
    [true, false, '2026-11-30', ['vencido', 'Vencido', -1]],
    [true, false, '2026-12-07', ['por-vencer', 'Por vencer', 6]],
    [true, false, '2026-12-08', ['vigente', 'Vigente', 7]],
];
foreach ($cases as [$received, $neverExpires, $expiry, $expected]) {
    if (estadoDocumentoChecklist($received, $neverExpires, $expiry, $today) !== $expected) {
        throw new RuntimeException('Estado incorrecto de la lista de documentos.');
    }
}
echo "Pruebas de lista de documentos correctas.\n";
