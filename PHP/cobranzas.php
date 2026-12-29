<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/cobranzas-datos.php';
require __DIR__ . '/cobranzas-adjuntos.php';
exigirPermiso('Cobranzas', 'ver');

$error = '';
$noticeMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['accion'] ?? null;
    exigirPermiso('Cobranzas', match ($action) {
        'editar_observacion' => 'editar',
        'eliminar_observacion' => 'eliminar',
        default => 'crear',
    });
    if (!$_POST && !$_FILES && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        http_response_code(413);
        exit('Los adjuntos superan el límite configurado en el servidor.');
    }
    if (!validCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('La sesión del formulario ha vencido.');
    }
    $loadId = $_POST['importacion_id'] ?? null;
    $selectedClients = $_POST['clientes'] ?? null;
    $observation = $_POST['observacion'] ?? null;
    $observationId = $_POST['observacion_id'] ?? null;
    $section = $_POST['seccion'] ?? null;
    $validAction = match ($action) {
        'agregar_observacion' => is_string($loadId) && ctype_digit($loadId) && (int) $loadId > 0
            && is_array($selectedClients) && array_is_list($selectedClients) && is_string($observation),
        'editar_observacion' => is_string($observationId) && ctype_digit($observationId) && is_string($observation),
        'eliminar_observacion' => is_string($observationId) && ctype_digit($observationId),
        default => false,
    };
    if (!$validAction || !is_string($section) || !in_array($section, ['pen', 'usd', 'todos'], true)) {
        http_response_code(400);
        exit('Los datos de la observación no son válidos.');
    }
    try {
        if ($action === 'agregar_observacion') {
            $attachments = adjuntosSubidosCobranzas($_FILES['adjuntos'] ?? null);
            $saved = agregarObservacionesCobranzas($db, (int) $loadId, $selectedClients, $observation, (int) $_SESSION['id_usuario'], $attachments);
            $_SESSION['cobranzas_aviso'] = $saved === 1 ? 'Observación guardada para 1 cliente.' : "Observación guardada para $saved clientes.";
        } elseif ($action === 'editar_observacion') {
            editarObservacionCobranzas($db, (int) $observationId, $observation, (int) $_SESSION['id_usuario']);
            $_SESSION['cobranzas_aviso'] = 'Observación actualizada.';
        } else {
            eliminarObservacionCobranzas($db, (int) $observationId);
            $_SESSION['cobranzas_aviso'] = 'Observación eliminada.';
        }
        header('Location: cobranzas.php' . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : '') . '#clientes-con-deuda-' . $section, true, 303);
        exit;
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (RuntimeException | PDOException $exception) {
        error_log('Smart Business observaciones de cobranzas: ' . $exception->getMessage());
        $error = 'No se pudo guardar el cambio en las observaciones. Contacta al administrador.';
    }
}
if (isset($_SESSION['cobranzas_aviso']) && is_string($_SESSION['cobranzas_aviso'])) {
    $noticeMessage = $_SESSION['cobranzas_aviso'];
    unset($_SESSION['cobranzas_aviso']);
}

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
$clientSearch = $_GET['buscar_clientes'] ?? '';
$pageValues = [
    'TODOS' => $_GET['pagina_clientes'] ?? '1',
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
    || !is_string($clientSearch) || mb_strlen($clientSearch) > 100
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
$clientSearch = trim($clientSearch);
$clientOptions = [];
$clientSearchOptions = [];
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
            $clientsByDebt = $clients;
            usort($clientsByDebt, static function (array $a, array $b): int {
                return (float) $b['deuda'] <=> (float) $a['deuda']
                    ?: strcmp($a['cliente_nombre'], $b['cliente_nombre'])
                    ?: strcmp($a['cliente_codigo'], $b['cliente_codigo']);
            });
            $dashboards[$dashboardCurrency] = [
                'summary' => $summary,
                'clientCount' => $clientCount,
                'topClients' => array_slice($clientsByDebt, 0, 10),
                'positiveDocuments' => array_sum(array_column($clients, 'documentos')),
            ];
        }
        $clientSearchOptions = clientesConDeudaUnificadaCobranzas($db, (int) $load['id'], $start, $end, $clientCode === '' ? null : $clientCode, $month);
        $clients = $clientSearch === ''
            ? $clientSearchOptions
            : clientesConDeudaUnificadaCobranzas($db, (int) $load['id'], $start, $end, $clientCode === '' ? null : $clientCode, $month, $clientSearch);
        $unifiedClientCount = count($clients);
        $clientPages = max(1, (int) ceil($unifiedClientCount / 25));
        $clientPage = min((int) $pageValues['TODOS'], $clientPages);
        $visibleClients = array_slice($clients, ($clientPage - 1) * 25, 25);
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
<?php if ($error !== ''): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($noticeMessage !== ''): ?><p class="notice" role="status"><?= e($noticeMessage) ?></p><?php endif; ?>
<section class="collections-filters card" aria-label="Filtros de la cartera">
    <form method="get" class="collections-filter-form">
        <div class="collections-client-filter">
            <label id="collections-client-label" for="collections-client-select">Cliente</label>
            <div class="collections-client-search-control" hidden>
                <input id="collections-client-search" type="search" placeholder="Todos los clientes; busca por nombre o RUC" aria-describedby="collections-client-help" autocomplete="off" role="combobox" aria-autocomplete="list" aria-controls="collections-client-options" aria-expanded="false">
                <ul id="collections-client-options" class="collections-debt-search-suggestions" role="listbox" aria-label="Clientes sugeridos" hidden>
                    <li class="collections-debt-search-empty" data-collections-client-empty role="presentation" hidden>No se encontraron clientes.</li>
                </ul>
            </div>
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
<?php $summaryLabels = etiquetasResumenCobranzas(); ?>
<?php foreach ($dashboards as $dashboardCurrency => $dashboard):
    $summary = $dashboard['summary'];
    $clientCount = $dashboard['clientCount'];
    $topClients = $dashboard['topClients'];
    $positiveDocuments = $dashboard['positiveDocuments'];
    $currencyId = strtolower($dashboardCurrency);
?>
<?php if ($currency === 'TODOS'): ?><h2 class="collections-currency-heading"><?= $dashboardCurrency === 'PEN' ? 'Soles' : 'Dólares' ?></h2><?php endif; ?>
<section class="collections-stats" aria-label="Indicadores de cobranza">
    <?php foreach ($summaryLabels as $key => $label): ?>
        <article class="collections-stat<?= in_array($key, ['cargos', 'saldo_neto'], true) ? ' collections-stat-payment-highlight' : '' ?>"><div><strong><?= e(dineroCobranzas($summary[$key], $dashboardCurrency)) ?></strong><span><?= e($label) ?></span></div></article>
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
        <div><h2 id="collections-analysis-title-<?= $currencyId ?>">Análisis de la cartera</h2><p><?= e($periodLabel) ?> · <?= $dashboardCurrency === 'PEN' ? 'Soles' : 'Dólares' ?> · Todo saldo pendiente del reporte; no descuenta saldos a favor.</p></div>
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
<?php
    $currencyId = 'todos';
    $clientCount = $unifiedClientCount;
    $canAddObservations = puede('Cobranzas', 'crear');
    $canEditObservations = puede('Cobranzas', 'editar');
    $canDeleteObservations = puede('Cobranzas', 'eliminar');
    try {
        $clientObservations = observacionesClientesCobranzas($db, array_column($visibleClients, 'cliente_codigo'));
    } catch (PDOException $exception) {
        error_log('Smart Business consulta de observaciones de cobranzas: ' . $exception->getMessage());
        $clientObservations = [];
    }
    $dashboardReturn = [
        'anio' => $yearValue,
        'mes' => $monthValue,
        'moneda' => $currency,
        'cliente' => $clientCode,
        'carga' => (int) $load['id'],
        'pagina_clientes_pen' => (int) $pageValues['PEN'],
        'pagina_clientes_usd' => (int) $pageValues['USD'],
        'pagina_clientes' => $clientPage,
        'buscar_clientes' => $clientSearch,
        'seccion' => $currencyId,
    ];
?>
<section id="clientes-con-deuda-<?= $currencyId ?>" class="collections-panel collections-debt-list card">
    <h2>Clientes con deuda en soles y dólares (<?= $clientCount ?>)</h2>
    <p>Importes positivos pendientes del período seleccionado, en orden alfabético y unificados por cliente. Se muestran ambas monedas, independientemente del filtro de los indicadores, sin convertirlas ni sumarlas. Todo saldo positivo del reporte permanece pendiente hasta una carga posterior, y los saldos a favor no se descuentan.</p>
    <form method="get" action="#clientes-con-deuda-todos" class="contracts-search">
        <?php foreach (['anio' => $yearValue, 'mes' => $monthValue, 'moneda' => $currency, 'cliente' => $clientCode, 'carga' => $load['id']] as $key => $value): ?>
            <input type="hidden" name="<?= e($key) ?>" value="<?= e((string) $value) ?>">
        <?php endforeach; ?>
        <div class="collections-debt-search-control">
            <label class="sr-only" for="debt-client-search">Buscar cliente por nombre o código</label>
            <input type="search" id="debt-client-search" name="buscar_clientes" maxlength="100" value="<?= e($clientSearch) ?>" placeholder="Buscar cliente por nombre o código / RUC" autocomplete="off" role="combobox" aria-autocomplete="list" aria-controls="debt-client-suggestions" aria-expanded="false">
            <ul id="debt-client-suggestions" class="collections-debt-search-suggestions" role="listbox" aria-label="Clientes sugeridos" hidden>
                <?php foreach ($clientSearchOptions as $suggestion): ?>
                <li role="presentation">
                    <button type="button" role="option" tabindex="-1" data-debt-client-option data-code="<?= e($suggestion['cliente_codigo']) ?>" data-name="<?= e($suggestion['cliente_nombre']) ?>" aria-selected="false">
                        <span><?= e($suggestion['cliente_nombre']) ?></span>
                        <small><?= e($suggestion['cliente_codigo']) ?></small>
                    </button>
                </li>
                <?php endforeach; ?>
                <li class="collections-debt-search-empty" data-debt-client-empty role="presentation" hidden>No se encontraron clientes.</li>
            </ul>
        </div>
        <button type="submit">Buscar</button>
    </form>
    <?php if ($visibleClients): ?>
    <p class="recurring-scroll-hint">Desliza horizontalmente para ver todas las columnas. La búsqueda de documentos abarca toda la carga, no solo el período.</p>
    <?php if ($canAddObservations): ?>
    <div class="collections-observation-toolbar">
        <button type="button" class="button-secondary" data-observation-open="<?= $currencyId ?>" disabled>Añadir observación a seleccionados (<span data-observation-count="<?= $currencyId ?>">0</span>)</button>
    </div>
    <?php endif; ?>
    <div class="table-wrap" role="region" aria-label="Clientes con deuda" tabindex="0">
        <table class="collections-clients-table">
            <thead><tr><?php if ($canAddObservations): ?><th class="collections-select-cell"><input type="checkbox" data-observation-all="<?= $currencyId ?>" aria-label="Seleccionar todos los clientes de la página"></th><?php endif; ?><th>Cliente / código</th><th>Vencido</th><th>No vencido (incluye hoy)</th><th>Sin vencimiento</th><th>Deuda positiva</th><th>Observaciones</th><th>Detalle</th></tr></thead>
            <tbody><?php foreach ($visibleClients as $client): $observations = $clientObservations[$client['cliente_codigo']] ?? []; ?><tr>
                <?php if ($canAddObservations): ?><td class="collections-select-cell"><input type="checkbox" form="observation-form-<?= $currencyId ?>" name="clientes[]" value="<?= e($client['cliente_codigo']) ?>" data-observation-client="<?= $currencyId ?>" data-name="<?= e($client['cliente_nombre']) ?>" aria-label="Seleccionar a <?= e($client['cliente_nombre']) ?>"></td><?php endif; ?>
                <td><?= e($client['cliente_nombre']) ?><br><small><?= e($client['cliente_codigo']) ?></small></td>
                <?php foreach (['vencido', 'por_vencer', 'sin_vencimiento', 'deuda'] as $amountKey): ?>
                <td class="statement-amounts"><span><?= e(dineroCobranzas($client[$amountKey . '_pen'], 'PEN')) ?></span><span><?= e(dineroCobranzas($client[$amountKey . '_usd'], 'USD')) ?></span></td>
                <?php endforeach; ?>
                <td class="collections-observations-cell">
                    <?php if ($observations): ?>
                    <details class="collections-more-documents collections-observations-list">
                        <summary>Observaciones (<?= count($observations) ?>)</summary>
                        <?php foreach ($observations as $observation): ?>
                        <article>
                            <p><?= e($observation['observacion']) ?></p>
                            <small><?= e($observation['fecha']) ?><?= $observation['usuario'] !== null ? ' · ' . e($observation['usuario']) : '' ?><?php if ($observation['editado_fecha'] !== null): ?> · editado <?= e($observation['editado_fecha']) ?><?= $observation['editado_usuario'] !== null ? ' por ' . e($observation['editado_usuario']) : '' ?><?php endif; ?></small>
                            <?php foreach ($observation['adjuntos'] as $attachment): ?>
                            <span class="collections-attachment">
                                <?= e($attachment['nombre']) ?> (<?= e(tamanoAdjuntoCobranzas((int) $attachment['tamano'])) ?>)
                                <a href="cobranzas-adjunto.php?id=<?= (int) $attachment['id'] ?>&amp;vista=1" target="_blank" rel="noopener">Ver</a> ·
                                <a href="cobranzas-adjunto.php?id=<?= (int) $attachment['id'] ?>">Descargar</a>
                            </span>
                            <?php endforeach; ?>
                            <?php if ($canEditObservations || $canDeleteObservations): ?>
                            <div class="collections-observation-row-actions">
                                <?php if ($canEditObservations): ?><button type="button" class="collections-link-button" data-observation-edit="<?= $currencyId ?>" data-id="<?= (int) $observation['id'] ?>" data-text="<?= e($observation['observacion']) ?>">Editar</button><?php endif; ?>
                                <?php if ($canDeleteObservations): ?>
                                <form method="post" data-confirm="¿Eliminar esta observación<?= $observation['adjuntos'] ? ' y sus adjuntos' : '' ?>?" action="cobranzas.php<?= ($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . e($_SERVER['QUERY_STRING']) : '' ?>">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="accion" value="eliminar_observacion">
                                    <input type="hidden" name="observacion_id" value="<?= (int) $observation['id'] ?>">
                                    <input type="hidden" name="seccion" value="<?= $currencyId ?>">
                                    <button type="submit" class="collections-link-button">Eliminar</button>
                                </form>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </article>
                        <?php endforeach; ?>
                    </details>
                    <?php else: ?>—<?php endif; ?>
                </td>
                <td>
                    <a href="cobros-recurrentes.php?<?= e(http_build_query(['carga' => $load['id'], 'moneda' => 'TODOS', 'buscar' => $client['cliente_codigo'], 'volver' => $dashboardReturn])) ?>">Buscar documentos</a>
                    <br><a href="estado-cuenta.php?<?= e(http_build_query(['carga' => $load['id'], 'cliente' => $client['cliente_codigo']])) ?>">Generar estado de cuenta</a>
                    <?php if ($canAddObservations): ?><br><button type="button" class="collections-link-button" data-observation-single="<?= $currencyId ?>" data-code="<?= e($client['cliente_codigo']) ?>">Añadir observación</button><?php endif; ?>
                </td>
            </tr><?php endforeach; ?></tbody>
        </table>
    </div>
    <?php if ($canAddObservations): ?>
    <dialog id="observation-dialog-<?= $currencyId ?>" class="collections-observation-dialog" aria-labelledby="observation-title-<?= $currencyId ?>">
        <form method="post" enctype="multipart/form-data" id="observation-form-<?= $currencyId ?>" action="cobranzas.php<?= ($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . e($_SERVER['QUERY_STRING']) : '' ?>">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="accion" value="agregar_observacion">
            <input type="hidden" name="importacion_id" value="<?= (int) $load['id'] ?>">
            <input type="hidden" name="seccion" value="<?= $currencyId ?>">
            <h2 id="observation-title-<?= $currencyId ?>">Añadir observación</h2>
            <p>Se registrará para:</p>
            <ul class="collections-observation-clients" data-observation-list="<?= $currencyId ?>"></ul>
            <label>Observación
                <textarea name="observacion" rows="5" maxlength="1000" required></textarea>
            </label>
            <label>Correos de sustento (opcional)
                <input type="file" name="adjuntos[]" multiple accept=".eml,.msg,.pdf">
                <small>Hasta 5 archivos .eml, .msg o PDF de 10 MB cada uno.</small>
            </label>
            <div class="collections-observation-actions">
                <button type="button" class="button-secondary" data-observation-cancel="<?= $currencyId ?>">Cancelar</button>
                <button type="submit">Guardar observación</button>
            </div>
        </form>
    </dialog>
    <?php endif; ?>
    <?php if ($canEditObservations): ?>
    <dialog id="observation-edit-dialog-<?= $currencyId ?>" class="collections-observation-dialog" aria-labelledby="observation-edit-title-<?= $currencyId ?>">
        <form method="post" action="cobranzas.php<?= ($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . e($_SERVER['QUERY_STRING']) : '' ?>">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="accion" value="editar_observacion">
            <input type="hidden" name="observacion_id" value="">
            <input type="hidden" name="seccion" value="<?= $currencyId ?>">
            <h2 id="observation-edit-title-<?= $currencyId ?>">Editar observación</h2>
            <label>Observación
                <textarea name="observacion" rows="5" maxlength="1000" required></textarea>
            </label>
            <div class="collections-observation-actions">
                <button type="button" class="button-secondary" data-observation-edit-cancel="<?= $currencyId ?>">Cancelar</button>
                <button type="submit">Guardar cambios</button>
            </div>
        </form>
    </dialog>
    <?php endif; ?>
    <?php $clientQuery = ['mes' => $monthValue, 'anio' => $yearValue, 'moneda' => $currency, 'cliente' => $clientCode, 'carga' => $load['id'], 'buscar_clientes' => $clientSearch]; $pageKey = 'pagina_clientes'; ?>
    <nav class="recurring-pagination" aria-label="Páginas de clientes">
        <?php if ($clientPage > 1): ?><a href="?<?= e(http_build_query(array_merge($clientQuery, [$pageKey => $clientPage - 1]))) ?>#clientes-con-deuda-<?= $currencyId ?>">Anterior</a><?php endif; ?>
        <span>Página <?= $clientPage ?> de <?= $clientPages ?></span>
        <?php if ($clientPage < $clientPages): ?><a href="?<?= e(http_build_query(array_merge($clientQuery, [$pageKey => $clientPage + 1]))) ?>#clientes-con-deuda-<?= $currencyId ?>">Siguiente</a><?php endif; ?>
    </nav>
    <?php else: ?><p class="recurring-empty">No hay clientes con deuda positiva para estos filtros.</p><?php endif; ?>
</section>
<?php endif; ?>
<?php portalEnd(); ?>
