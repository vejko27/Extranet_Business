<?php
declare(strict_types=1);

require __DIR__ . '/../clientes-comunes.php';
require __DIR__ . '/../layout.php';

$grants = [];
function puede(string $module, string $action): bool
{
    global $grants;
    return !empty($grants[$module][$action]);
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrfToken(): string
{
    return 'token-prueba';
}

$cases = [
    [[], [false, false, false, false]],
    [['Operativos' => ['ver' => true]], [true, false, false, false]],
    [['Operativos' => ['ver' => true], 'Clientes' => ['crear' => true, 'editar' => true, 'eliminar' => true]], [true, false, false, false]],
    [['Operativos' => ['crear' => true, 'editar' => true, 'eliminar' => true]], [false, false, false, false]],
    [['Clientes' => ['ver' => true, 'crear' => true, 'editar' => true, 'eliminar' => true]], [true, true, true, true]],
    [['Clientes' => ['ver' => true]], [true, false, false, false]],
];

foreach ($cases as [$grants, $expected]) {
    $actual = permisosClientes();
    if (array_values($actual) !== $expected) {
        throw new RuntimeException('Los permisos de clientes no coinciden con los esperados.');
    }
}

$_SESSION = ['rol_id' => 2];
$_SERVER['SCRIPT_NAME'] = '/PHP/clientes.php';
foreach ([
    [['Operativos' => ['ver' => true]], true, false],
    [['Clientes' => ['ver' => true]], false, true],
    [[], false, false],
] as [$grants, $operativos, $comercial]) {
    ob_start();
    portalStart('Prueba');
    portalEnd();
    $html = ob_get_clean();
    if ((str_contains($html, 'aria-label="Operativos"') !== $operativos)
        || (str_contains($html, 'aria-label="Área Comercial"') !== $comercial)
    ) {
        throw new RuntimeException('El menú no coincide con los permisos.');
    }
}

echo "Permisos de clientes correctos.\n";
