<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/vacaciones-calculo.php';

$cases = [
    ['2022-05-10', null, '2022-05-09', 0],
    ['2022-05-10', null, '2023-05-09', 0],
    ['2022-05-10', null, '2023-05-10', 30],
    ['2022-05-10', null, '2024-12-31', 60],
    ['2022-05-10', '2024-05-09', '2026-12-31', 30],
    ['2022-05-10', '2024-05-10', '2026-12-31', 60],
    ['2024-02-29', null, '2025-02-28', 0],
    ['2024-02-29', null, '2025-03-01', 30],
    ['2024-02-29', null, '2028-02-29', 120],
];
foreach ($cases as [$entry, $end, $cutoff, $expected]) {
    if (diasVacacionesGanados($entry, $end, $cutoff) !== $expected) {
        throw new RuntimeException("Días ganados incorrectos: $entry, $end, $cutoff.");
    }
}
echo "Pruebas de vacaciones correctas.\n";
