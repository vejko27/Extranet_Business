<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/clientes-comunes.php';
require dirname(__DIR__) . '/basc-criticidad.php';

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$clients = [
    [
        'id' => 1, 'razon_social' => 'Cliente ficticio', 'ruc' => '123', 'tipo' => 'nacional',
        'certificado' => 'BASC', 'fecha_registro' => '2025-01-01', 'acuerdo_seguridad' => 'si',
        'ddjj' => 'si', 'estado' => 'homologado', 'motivo_pendiente' => '',
        'cadena_suministro' => 'si', 'contacto_mercaderia' => 'si', 'menos_dos_anos' => 'si',
        'sin_certificacion' => 'no', 'sin_historial' => 'no',
    ],
];
$canCreate = false;
$canEdit = true;
$canArchive = false;
$clientFilters = true;
$listTitle = 'Clientes';
$emptyMessage = 'Sin clientes';

foreach ([true, false] as $canViewClassification) {
    ob_start();
    require dirname(__DIR__) . '/clientes-listado.php';
    $html = ob_get_clean();
    $document = new DOMDocument();
    @$document->loadHTML('<?xml encoding="UTF-8">' . $html);
    $xpath = new DOMXPath($document);
    if ($xpath->query('//table[@id="clients-active-table"]//th[normalize-space()="Criticidad"]')->length !== 0
        || $xpath->query('//table[@id="clients-active-table"]//td[@data-label="Criticidad"]')->length !== 0
        || $xpath->query('//table[@id="clients-active-table"]//a[contains(@href,"clientes.php?editar=1")]')->length !== 1
    ) {
        throw new RuntimeException('El listado no muestra las columnas y acciones esperadas.');
    }
    $classifiedRows = $xpath->query('//table[@id="clients-active-table"]//tr[@data-classification="critico"]')->length;
    $classificationFilter = $xpath->query('//select[@id="clients-search-classification"]')->length;
    if ($classifiedRows !== (int) $canViewClassification || $classificationFilter !== (int) $canViewClassification) {
        throw new RuntimeException('El filtro de criticidad o su restricción de acceso cambió.');
    }
}

$clientFilters = false;
$bascClassificationFilter = true;
ob_start();
require dirname(__DIR__) . '/clientes-buscador.php';
$html = ob_get_clean();
$document = new DOMDocument();
@$document->loadHTML('<?xml encoding="UTF-8">' . $html);
$xpath = new DOMXPath($document);
if ($xpath->query('//select[@id="clients-search-classification"]/option[@value="critico"]')->length !== 1
    || $xpath->query('//select[@id="clients-search-classification"]/option[@value="no_critico"]')->length !== 1
    || $xpath->query('//select[@id="clients-search-classification"]/option[@value=""]')->length !== 1
    || $xpath->query('//select[@id="clients-search-state"]')->length !== 0
) {
    throw new RuntimeException('El buscador BASC no muestra los filtros esperados.');
}

echo "Listado de clientes: OK\n";
