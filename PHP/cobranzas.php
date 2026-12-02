<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/cobranzas-datos.php';
exigirPermiso('Cobranzas', 'ver');

$months = [
    1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
    5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
    9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
];
$legacyPeriod = $_GET['periodo'] ?? null;
$monthValue = $legacyPeriod === 'anual' ? 'todos' : ($_GET['mes'] ?? (string) (int) date('n'));
$yearValue = $_GET['anio'] ?? date('Y');
$currency = $_GET['moneda'] ?? 'PEN';
$clientCode = $_GET['cliente'] ?? '';
$pageValues = [
    'PEN' => $_GET['pagina_clientes_pen'] ?? ($_GET['pagina_clientes'] ?? '1'),
    'USD' => $_GET['pagina_clientes_usd'] ?? ($_GET['pagina_clientes'] ?? '1'),
];
$lastYear = (int) date('Y') + 1;
if (($legacyPeriod !== null && (!is_string($legacyPeriod) || !in_array($legacyPeriod, ['mensual', 'anual'], true)))
    || !is_string($monthValue) || ($monthValue !== 'todos' && (!ctype_digit($monthValue) || !isset($months[(int) $monthValue])))
    || !is_string($yearValue) || ($yearValue !== 'todos'
        && (preg_match('/\A[0-9]{4}\z/', $yearValue) !== 1 || (int) $yearValue < 2018 || (int) $yearValue > $lastYear))
    || !is_string($currency) || !in_array($currency, ['PEN', 'USD', 'TODOS'], true)
    || !is_string($clientCode) || mb_strlen($clientCode) > 100
) {
    http_response_code(400);
    exit('Selecciona filtros válidos.');
}
foreach ($pageValues as $pageValue) {
    if (!is_string($pageValue) || !ctype_digit($pageValue) || (int) $pageValue < 1 || (int) $pageValue > 10000) {
        http_response_code(400);
        exit('Selecciona filtros válidos.');
    }
}
$currencies = $currency === 'TODOS' ? ['PEN', 'USD'] : [$currency];
$clientOptions = [];
$dashboards = [];
try {
    $loads = cargasCobranzas($db);
    $load = cargaCobranzas($loads, $_GET['carga'] ?? null);
    $start = null;
    $end = null;
    $month = $yearValue === 'todos' && $monthValue !== 'todos' ? (int) $monthValue : null;
    if ($yearValue !== 'todos') {
        $start = sprintf('%04d-%02d-01', (int) $yearValue, $monthValue === 'todos' ? 1 : (int) $monthValue);
        $end = (new DateTimeImmutable($start))->modify($monthValue === 'todos' ? '+1 year' : '+1 month')->format('Y-m-d');
    }
    if ($load !== null) {
        $clientOptions = clientesCobranzas($db, (int) $load['id']);
        foreach ($currencies as $dashboardCurrency) {
            $selectedClient = $clientCode === '' ? null : $clientCode;
            $summary = resumenCobranzas($db, (int) $load['id'], $dashboardCurrency, $start, $end, '', 'todos', $selectedClient, $month);
            $clients = clientesConDeudaCobranzas($db, (int) $load['id'], $dashboardCurrency, $start, $end, $selectedClient, $month);
            $clientCount = count($clients);
            $clientPages = max(1, (int) ceil($clientCount / 25));
            $clientPage = min((int) $pageValues[$dashboardCurrency], $clientPages);
            $visibleClients = array_slice($clients, ($clientPage - 1) * 25, 25);
            $clientDocuments = documentosClientesConDeudaCobranzas($db, (int) $load['id'], $dashboardCurrency, $start, $end, $visibleClients, $month);
            $clientsByDebt = $clients;
            usort($clientsByDebt, static function (array $a, array $b): int {
                return (float) $b['deuda'] <=> (float) $a['deuda']
                    ?: strcmp($a['cliente_nombre'], $b['cliente_nombre'])
                    ?: strcmp($a['cliente_codigo'], $b['cliente_codigo']);
            });
            $dashboards[$dashboardCurrency] = [
                'summary' => $summary,
                'clientCount' => $clientCount,
                'clientPages' => $clientPages,
                'clientPage' => $clientPage,
                'visibleClients' => $visibleClients,
                'clientDocuments' => $clientDocuments,
                'topClients' => array_slice($clientsByDebt, 0, 10),
                'positiveDocuments' => array_sum(array_column($clients, 'documentos')),
            ];
        }
    }
} catch (InvalidArgumentException $exception) {
    http_response_code(400);
    exit(e($exception->getMessage()));
} catch (PDOException $exception) {
    error_log('Smart Business tablero de cobranzas: ' . $exception->getMessage());
    http_response_code(503);
    exit('No se pudo consultar cobranzas. Verifica que el esquema esté instalado.');
}
$periodLabel = $yearValue === 'todos'
    ? ($monthValue === 'todos' ? 'Todos los años' : $months[(int) $monthValue] . ' de todos los años')
    : ($monthValue === 'todos' ? 'Año ' . $yearValue : $months[(int) $monthValue] . ' ' . $yearValue);

portalStart('Cobranzas');
?>
<div class="clients-header">
    <?php portalBrand(); ?>
    <div><h1>Cobranzas</h1><p>Resumen y seguimiento de la cartera importada.</p></div>
</div>
<section class="collections-filters card" aria-label="Filtros de la cartera">
    <form method="get" class="collections-filter-form">
        <div class="collections-client-filter">
            <label id="collections-client-label" for="collections-client-select">Cliente</label>
            <input id="collections-client-search" type="search" list="collections-client-options" placeholder="Todos los clientes; busca por nombre o RUC" aria-describedby="collections-client-help" autocomplete="off" hidden>
            <datalist id="collections-client-options"></datalist>
            <select id="collections-client-select" name="cliente"><option value="">Todos los clientes</option><?php if ($clientCode !== '' && !in_array($clientCode, array_column($clientOptions, 'cliente_codigo'), true)): ?><option value="<?= e($clientCode) ?>" selected><?= e($clientCode) ?> (sin datos en esta carga)</option><?php endif; ?><?php foreach ($clientOptions as $option): ?><option value="<?= e($option['cliente_codigo']) ?>"<?= $clientCode === $option['cliente_codigo'] ? ' selected' : '' ?>><?= e($option['cliente_nombre'] . ' (' . $option['cliente_codigo'] . ')') ?></option><?php endforeach; ?></select>
            <small id="collections-client-help" class="sr-only" hidden>Selecciona un cliente de la lista o borra la búsqueda para ver todos.</small>
        </div>
        <label>Año <select name="anio"><option value="todos"<?= $yearValue === 'todos' ? ' selected' : '' ?>>Todos</option><?php for ($optionYear = $lastYear; $optionYear >= 2018; $optionYear--): ?><option value="<?= $optionYear ?>"<?= $yearValue !== 'todos' && $optionYear === (int) $yearValue ? ' selected' : '' ?>><?= $optionYear ?></option><?php endfor; ?></select></label>
        <label>Mes <select name="mes"><option value="todos"<?= $monthValue === 'todos' ? ' selected' : '' ?>>Todos los meses</option><?php foreach ($months as $number => $label): ?><option value="<?= $number ?>"<?= $monthValue !== 'todos' && $number === (int) $monthValue ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <label>Moneda <select name="moneda"><option value="PEN"<?= $currency === 'PEN' ? ' selected' : '' ?>>Soles</option><option value="USD"<?= $currency === 'USD' ? ' selected' : '' ?>>Dólares</option><option value="TODOS"<?= $currency === 'TODOS' ? ' selected' : '' ?>>Todas las monedas</option></select></label>
        <?php if ($load !== null): ?><label>Carga <select name="carga"><?php foreach ($loads as $item): ?><option value="<?= (int) $item['id'] ?>"<?= (int) $item['id'] === (int) $load['id'] ? ' selected' : '' ?>><?= e($item['creado_en'] . ' — ' . $item['archivo']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
        <button type="submit">Consultar</button>
    </form>
</section>
<aside class="cobranzas-info" aria-labelledby="cobranzas-info-title">
    <strong id="cobranzas-info-title" class="cobranzas-info-title">Documentos emitidos por SINTAD</strong>
    <p>Se identifican con estas letras:</p>
    <ul class="cobranzas-info-codes">
        <li><span>F</span> Facturas</li>
        <li><span>Z</span> Reembolsables</li>
        <li><span>B</span> Boletas</li>
        <li><span>C</span> Notas de crédito</li>
        <li><span>D</span> Notas de débito</li>
    </ul>
    <p>En los saldos a favor, el número de asiento contable sigue esta estructura: <code>26-00/10-0400028</code>. En este ejemplo, los dos primeros dígitos corresponden al año (<mark>26</mark>) y los dos dígitos después de la barra corresponden al mes (<mark>10</mark>). Así se identifica el anticipo y el año y mes al que corresponde.</p>
</aside>
<?php if ($load === null): ?>
    <p class="collections-notice">Todavía no hay datos. Sube un reporte en <a href="cobros-recurrentes.php">Clientes por Cobrar</a>.</p>
<?php else: ?>
<p class="collections-notice" role="status">Período: <?= e($periodLabel) ?>. Reporte del <?= e($load['desde']) ?> al <?= e($load['hasta']) ?>, cargado el <?= e($load['creado_en']) ?>. Los saldos corresponden a esa carga; el estado de vencimiento se calcula a la fecha actual.</p>
<?php foreach ($dashboards as $dashboardCurrency => $dashboard):
    $summary = $dashboard['summary'];
    $clientCount = $dashboard['clientCount'];
    $clientPages = $dashboard['clientPages'];
    $clientPage = $dashboard['clientPage'];
    $visibleClients = $dashboard['visibleClients'];
    $clientDocuments = $dashboard['clientDocuments'];
    $topClients = $dashboard['topClients'];
    $positiveDocuments = $dashboard['positiveDocuments'];
    $currencyId = strtolower($dashboardCurrency);
?>
<?php if ($currency === 'TODOS'): ?><h2 class="collections-currency-heading"><?= $dashboardCurrency === 'PEN' ? 'Soles' : 'Dólares' ?></h2><?php endif; ?>
<section class="collections-stats" aria-label="Indicadores de cobranza">
    <?php foreach (['deuda' => 'Deuda positiva', 'vencido' => 'Vencido', 'por_vencer' => 'No vencido (incluye hoy)', 'sin_vencimiento' => 'Deuda sin vencimiento', 'favor' => 'Saldos a favor', 'cargos' => 'Cargos del reporte', 'abonos' => 'Abonos del reporte'] as $key => $label): ?>
        <article class="collections-stat"><div><strong><?= e(dineroCobranzas($summary[$key], $dashboardCurrency)) ?></strong><span><?= e($label) ?></span></div></article>
    <?php endforeach; ?>
</section>
<?php
$agingLabels = [
    'por_vencer' => 'No vencida (incluye hoy)',
    'atraso_1_30' => 'Vencida de 1 a 30 días',
    'atraso_31_60' => 'Vencida de 31 a 60 días',
    'atraso_61_90' => 'Vencida de 61 a 90 días',
    'atraso_91_180' => 'Vencida de 91 a 180 días',
    'atraso_mas_180' => 'Vencida más de 180 días',
    'sin_vencimiento' => 'Sin fecha de vencimiento',
];
$maxAging = max(1, ...array_map(static fn(string $key): float => (float) $summary[$key], array_keys($agingLabels)));
$maxClientDebt = $topClients ? (float) $topClients[0]['deuda'] : 1;
?>
<section class="collections-analysis" aria-labelledby="collections-analysis-title-<?= $currencyId ?>">
    <div class="collections-analysis-header">
        <div><h2 id="collections-analysis-title-<?= $currencyId ?>">Análisis de la cartera</h2><p><?= e($periodLabel) ?> · <?= $dashboardCurrency === 'PEN' ? 'Soles' : 'Dólares' ?> · Saldos positivos, sin descontar saldos a favor.</p></div>
        <a href="cobros-recurrentes.php?<?= e(http_build_query(['carga' => $load['id'], 'moneda' => $dashboardCurrency])) ?>">Ver documentos de toda la carga</a>
    </div>
    <div class="collections-analysis-stats">
        <div><strong><?= (int) $clientCount ?></strong><span>Clientes con deuda</span></div>
        <div><strong><?= (int) $positiveDocuments ?></strong><span>Documentos con deuda</span></div>
        <div><strong><?= e(dineroCobranzas($summary['deuda'], $dashboardCurrency)) ?></strong><span>Total de deudas</span></div>
        <div><strong><?= e(dineroCobranzas($summary['vencido'], $dashboardCurrency)) ?></strong><span>Deuda vencida</span></div>
    </div>
    <div class="collections-analysis-charts">
        <section class="collections-panel card" aria-labelledby="collections-aging-title-<?= $currencyId ?>">
            <h2 id="collections-aging-title-<?= $currencyId ?>">Cartera por antigüedad</h2>
            <p>Distribución de las deudas según su fecha de vencimiento.</p>
            <ul class="collections-chart">
                <?php foreach ($agingLabels as $key => $label): ?>
                    <li>
                        <div class="collections-chart-label"><span><?= e($label) ?></span><strong><?= e(dineroCobranzas($summary[$key], $dashboardCurrency)) ?></strong></div>
                        <progress value="<?= e((string) $summary[$key]) ?>" max="<?= e((string) $maxAging) ?>" aria-label="<?= e($label . ': ' . dineroCobranzas($summary[$key], $dashboardCurrency)) ?>"></progress>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
        <section class="collections-panel card" aria-labelledby="collections-clients-title-<?= $currencyId ?>">
            <h2 id="collections-clients-title-<?= $currencyId ?>">Cartera por cliente</h2>
            <p>Hasta 10 clientes con mayor deuda del período seleccionado.</p>
            <?php if ($topClients): ?>
            <ol class="collections-chart">
                <?php foreach ($topClients as $client): ?>
                    <li>
                        <div class="collections-chart-label"><span><?= e($client['cliente_nombre']) ?> <small>(<?= e($client['cliente_codigo']) ?>)</small></span><strong><?= e(dineroCobranzas($client['deuda'], $dashboardCurrency)) ?></strong></div>
                        <progress value="<?= e((string) $client['deuda']) ?>" max="<?= e((string) $maxClientDebt) ?>" aria-label="<?= e($client['cliente_nombre'] . ': ' . dineroCobranzas($client['deuda'], $dashboardCurrency)) ?>"></progress>
                    </li>
                <?php endforeach; ?>
            </ol>
            <?php else: ?><p class="collections-analysis-empty">No hay clientes con deuda para los filtros seleccionados.</p><?php endif; ?>
        </section>
    </div>
</section>
<?php endforeach; ?>
<?php foreach ($dashboards as $dashboardCurrency => $dashboard):
    $clientCount = $dashboard['clientCount'];
    $clientPages = $dashboard['clientPages'];
    $clientPage = $dashboard['clientPage'];
    $visibleClients = $dashboard['visibleClients'];
    $clientDocuments = $dashboard['clientDocuments'];
    $currencyId = strtolower($dashboardCurrency);
?>
<section id="clientes-con-deuda-<?= $currencyId ?>" class="collections-panel collections-debt-list card">
    <h2>Clientes con deuda<?= $currency === 'TODOS' ? ($dashboardCurrency === 'PEN' ? ' en soles' : ' en dólares') : '' ?> (<?= $clientCount ?>)</h2>
    <p>Importes positivos del período seleccionado, ordenados por deuda vencida. Los saldos a favor no se descuentan.</p>
    <?php if ($visibleClients): ?>
    <p class="recurring-scroll-hint">Desliza horizontalmente para ver todas las columnas. La búsqueda de documentos abarca toda la carga, no solo el período.</p>
    <div class="table-wrap" role="region" aria-label="Clientes con deuda" tabindex="0">
        <table class="collections-clients-table">
            <thead><tr><th>Cliente / código</th><th>Documentos</th><th>Vencido</th><th>No vencido (incluye hoy)</th><th>Sin vencimiento</th><th>Deuda positiva</th><th>Detalle</th></tr></thead>
            <tbody><?php foreach ($visibleClients as $clientIndex => $client): $documents = $clientDocuments[$clientIndex]; ?><tr>
                <td><?= e($client['cliente_nombre']) ?><br><small><?= e($client['cliente_codigo']) ?></small></td>
                <td>
                    <strong><?= (int) $client['documentos'] ?></strong>
                    <ul class="collections-document-numbers"><?php foreach (array_slice($documents, 0, 3) as $document): ?><li><?= e($document) ?></li><?php endforeach; ?></ul>
                    <?php if (count($documents) > 3): ?>
                    <details class="collections-more-documents">
                        <summary>Ver <?= count($documents) - 3 ?> más</summary>
                        <ul class="collections-document-numbers"><?php foreach (array_slice($documents, 3) as $document): ?><li><?= e($document) ?></li><?php endforeach; ?></ul>
                    </details>
                    <?php endif; ?>
                </td>
                <td><?= e(dineroCobranzas($client['vencido'], $dashboardCurrency)) ?></td>
                <td><?= e(dineroCobranzas($client['por_vencer'], $dashboardCurrency)) ?></td>
                <td><?= e(dineroCobranzas($client['sin_vencimiento'], $dashboardCurrency)) ?></td>
                <td><?= e(dineroCobranzas($client['deuda'], $dashboardCurrency)) ?></td>
                <td><a href="cobros-recurrentes.php?<?= e(http_build_query(['carga' => $load['id'], 'moneda' => $dashboardCurrency, 'buscar' => $client['cliente_codigo']])) ?>">Buscar documentos</a></td>
            </tr><?php endforeach; ?></tbody>
        </table>
    </div>
    <?php $clientQuery = ['mes' => $monthValue, 'anio' => $yearValue, 'moneda' => $currency, 'cliente' => $clientCode, 'carga' => $load['id'], 'pagina_clientes_pen' => (int) $pageValues['PEN'], 'pagina_clientes_usd' => (int) $pageValues['USD']]; $pageKey = 'pagina_clientes_' . $currencyId; ?>
    <nav class="recurring-pagination" aria-label="Páginas de clientes">
        <?php if ($clientPage > 1): ?><a href="?<?= e(http_build_query(array_merge($clientQuery, [$pageKey => $clientPage - 1]))) ?>#clientes-con-deuda-<?= $currencyId ?>">Anterior</a><?php endif; ?>
        <span>Página <?= $clientPage ?> de <?= $clientPages ?></span>
        <?php if ($clientPage < $clientPages): ?><a href="?<?= e(http_build_query(array_merge($clientQuery, [$pageKey => $clientPage + 1]))) ?>#clientes-con-deuda-<?= $currencyId ?>">Siguiente</a><?php endif; ?>
    </nav>
    <?php else: ?><p class="recurring-empty">No hay clientes con deuda positiva para estos filtros.</p><?php endif; ?>
</section>
<?php endforeach; ?>
<?php endif; ?>
<?php portalEnd(); ?>
