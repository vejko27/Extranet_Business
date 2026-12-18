<?php
declare(strict_types=1);

require __DIR__ . '/../PHP/vencimientos.php';

$today = new DateTimeImmutable('2026-12-18');
$indefinite = '01 - a Plazo Indeterminado';
$cases = [
    [$indefinite, '', ['no-vence', 'No vence', null]],
    ['03 - por Inicio o Incremento de Actividad', '', ['pendiente', 'Fecha pendiente', null]],
    ['', '', ['pendiente', 'Fecha pendiente', null]],
    [$indefinite, '2026-12-25', ['vigente', 'Vigente', 7]],
    [$indefinite, '2026-12-18', ['vencido', 'Vencido', 0]],
];

foreach ($cases as [$type, $end, $expected]) {
    $actual = estadoVencimientoContrato($type, $end, $today);
    if ($actual !== $expected) {
        throw new RuntimeException('Estado incorrecto para ' . $type . ' / ' . $end);
    }
}

echo "Estados de contrato correctos.\n";
