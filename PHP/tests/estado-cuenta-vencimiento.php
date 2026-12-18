<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../cobranzas-datos.php';

$cases = [
    [null, 'Sin fecha', 'sin-fecha'],
    [-2, 'Venció hace 2 días', 'vencido'],
    [-1, 'Venció hace 1 día', 'vencido'],
    [0, 'Vence hoy', 'hoy'],
    [1, 'Vence en 1 día', 'proximo'],
    [2, 'Vence en 2 días', 'proximo'],
];

foreach ($cases as [$days, $text, $class]) {
    if (estadoVencimientoCobranzas($days) !== ['texto' => $text, 'clase' => $class]) {
        throw new RuntimeException('Estado de vencimiento incorrecto para ' . var_export($days, true));
    }
}

echo "Pruebas de vencimiento del estado de cuenta correctas.\n";
