<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../basc-criticidad.php';

$cases = [
    [[], 'sin_clasificar', 0, true],
    [['cadena_suministro' => 'no', 'contacto_mercaderia' => 'no', 'menos_dos_anos' => 'no', 'sin_certificacion' => 'no', 'sin_historial' => 'no'], 'sin_clasificar', 0, false],
    [['cadena_suministro' => 'si'], 'no_critico', 1, true],
    [['cadena_suministro' => 'si', 'contacto_mercaderia' => 'si'], 'no_critico', 2, true],
    [['cadena_suministro' => 'si', 'contacto_mercaderia' => 'si', 'menos_dos_anos' => 'si'], 'critico', 3, true],
];
foreach ($cases as [$answers, $key, $score, $missing]) {
    $result = criticidadBasc($answers);
    if ($result['key'] !== $key || $result['score'] !== $score || $result['missing'] !== $missing) {
        throw new RuntimeException('Clasificación BASC incorrecta.');
    }
}
echo "Clasificación BASC: OK\n";
