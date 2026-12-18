<?php
declare(strict_types=1);

require __DIR__ . '/../areas.php';
require __DIR__ . '/../manuales-acceso.php';
require __DIR__ . '/../layout.php';

$cases = [
    ['', false, false, false, []],
    ['comercial', false, false, true, ['operaciones' => 'Operaciones']],
    ['', false, true, true, ['operaciones' => 'Operaciones']],
    ['comercial', true, false, true, ['comercial' => 'Comercial', 'operaciones' => 'Operaciones']],
    ['operaciones', true, false, true, ['operaciones' => 'Operaciones']],
    ['comercial', true, false, false, ['comercial' => 'Comercial']],
    ['tesoreria', true, false, false, ['tesoreria' => 'Tesorería']],
    ['tesoreria', false, false, false, []],
    ['comercial', true, true, true, $areas],
];

foreach ($cases as [$userArea, $general, $allAreas, $operations, $expected]) {
    if (areasManualesPermitidas($areas, $userArea, $general, $allAreas, $operations) !== $expected) {
        throw new RuntimeException('Las áreas de manuales no coinciden con los permisos.');
    }
}

function puede(string $module, string $action): bool
{
    return $module === 'Manuales de Operaciones' && $action === 'ver';
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrfToken(): string
{
    return 'token-prueba';
}

class ManualesStatementPrueba
{
    public array $params = [];

    public function execute(array $params): void
    {
        $this->params = $params;
    }

    public function fetchColumn(): string
    {
        return 'comercial';
    }

    public function fetchAll(): array
    {
        $manuals = [
            ['id' => 1, 'titulo' => 'Manual operativo', 'area' => 'operaciones'],
            ['id' => 2, 'titulo' => 'Manual comercial', 'area' => 'comercial'],
        ];
        return array_values(array_filter($manuals, fn (array $manual): bool => in_array($manual['area'], $this->params, true)));
    }
}

class ManualesDatabasePrueba
{
    public function prepare(string $sql): ManualesStatementPrueba
    {
        return new ManualesStatementPrueba();
    }
}

$db = new ManualesDatabasePrueba();
$_SESSION = ['rol_id' => 2, 'id_usuario' => 1];
$_SERVER['SCRIPT_NAME'] = '/PHP/manuales.php';
ob_start();
portalStart('Prueba');
portalEnd();
$html = ob_get_clean();
if (!str_contains($html, 'Manual operativo') || str_contains($html, 'Manual comercial')
    || str_contains($html, 'Administrar manuales')
) {
    throw new RuntimeException('El menú de manuales no respeta el acceso de Operaciones.');
}

echo "Acceso a áreas de manuales correcto.\n";
