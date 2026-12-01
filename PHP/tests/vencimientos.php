<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/vencimientos.php';

$today = new DateTimeImmutable('2026-12-01');
$cases = [
    ['', ['pendiente', 'Fecha pendiente', null]],
    ['2026-12-08', ['vigente', 'Vigente', 7]],
    ['2026-12-07', ['por-vencer', 'Por vencer', 6]],
    ['2026-12-02', ['por-vencer', 'Por vencer', 1]],
    ['2026-12-01', ['vencido', 'Vencido', 0]],
    ['2026-11-30', ['vencido', 'Vencido', -1]],
];
foreach ($cases as [$date, $expected]) {
    if (estadoVencimiento($date, $today) !== $expected) {
        throw new RuntimeException('Estado incorrecto para: ' . $date);
    }
}
try {
    estadoVencimiento('2026-02-30', $today);
    throw new LogicException('Una fecha inválida fue aceptada.');
} catch (RuntimeException $exception) {
    // Fecha inválida rechazada.
}
echo "Pruebas de vencimientos correctas.\n";
