<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../database.php';
require __DIR__ . '/../clientes-comunes.php';

$db = database();
$db->exec(
    "CREATE TEMPORARY TABLE clientes (
        id INT UNSIGNED NOT NULL PRIMARY KEY,
        razon_social VARCHAR(200) NOT NULL,
        ruc VARCHAR(30) NOT NULL DEFAULT '',
        archivado TINYINT(1) NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
$db->exec(
    "INSERT INTO clientes (id, razon_social, ruc, archivado) VALUES
        (1, 'Empresa Uno', '12345678901', 0),
        (2, 'Empresa Archivada', '98765432109', 1),
        (3, 'Duplicado anterior', '', 0),
        (4, 'Duplicado anterior', '', 0),
        (5, ' Empresa con espacios ', ' 55555555555 ', 0)"
);

$cases = [
    ['nombre existente', ['razon_social' => 'empresa uno', 'ruc' => ''], null, 0],
    ['espacios en nombre', ['razon_social' => 'Empresa con espacios', 'ruc' => 'distinto'], null, 0],
    ['RUC existente', ['razon_social' => 'Otra empresa', 'ruc' => '12345678901'], null, 0],
    ['espacios en RUC', ['razon_social' => 'Otra empresa', 'ruc' => '55555555555'], null, 0],
    ['cliente archivado', ['razon_social' => 'Otra empresa', 'ruc' => '98765432109'], null, 1],
    ['nombre archivado', ['razon_social' => 'empresa archivada', 'ruc' => ''], null, 1],
    ['RUC vacío', ['razon_social' => 'Empresa nueva', 'ruc' => ''], null, null],
    ['editar mismo cliente', ['razon_social' => 'Empresa Uno', 'ruc' => '12345678901'],
        ['id' => 1, 'razon_social' => 'Empresa Uno', 'ruc' => '12345678901'], null],
    ['editar duplicado anterior', ['razon_social' => 'Duplicado anterior', 'ruc' => ''],
        ['id' => 3, 'razon_social' => 'Duplicado anterior', 'ruc' => ''], null],
    ['editar a nombre existente', ['razon_social' => 'Empresa Uno', 'ruc' => ''],
        ['id' => 3, 'razon_social' => 'Duplicado anterior', 'ruc' => ''], 0],
    ['editar a RUC existente', ['razon_social' => 'Duplicado anterior', 'ruc' => '98765432109'],
        ['id' => 3, 'razon_social' => 'Duplicado anterior', 'ruc' => ''], 1],
];

foreach ($cases as [$name, $values, $editing, $expected]) {
    $duplicate = clientDuplicate($db, $values, $editing);
    $actual = $duplicate === null ? null : (int) $duplicate['archivado'];
    if ($actual !== $expected) {
        throw new RuntimeException("Falló la prueba: $name");
    }
}

echo "Pruebas de clientes duplicados correctas.\n";
