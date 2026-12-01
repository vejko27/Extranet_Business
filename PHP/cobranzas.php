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
$period = $_GET['periodo'] ?? 'mensual';
$monthValue = $_GET['mes'] ?? (string) (int) date('n');
$yearValue = $_GET['anio'] ?? date('Y');
$currency = $_GET['moneda'] ?? 'PEN';
$pageValue = $_GET['pagina_clientes'] ?? '1';
$lastYear = (int) date('Y') + 1;
if (!is_string($period) || !in_array($period, ['mensual', 'anual'], true)
    || !is_string($monthValue) || !ctype_digit($monthValue) || !isset($months[(int) $monthValue])
    || !is_string($yearValue) || preg_match('/\A[0-9]{4}\z/', $yearValue) !== 1
    || (int) $yearValue < 2018 || (int) $yearValue > $lastYear
    || !is_string($currency) || !in_array($currency, ['PEN', 'USD'], true)
    || !is_string($pageValue) || !ctype_digit($pageValue) || (int) $pageValue < 1 || (int) $pageValue > 10000
) {
    http_response_code(400);
    exit('Selecciona filtros válidos.');
}
try {
    $loads = cargasCobranzas($db);
    $load = cargaCobranzas($loads, $_GET['carga'] ?? null);
    $month = (int) $monthValue;
    $year = (int) $yearValue;
    $start = sprintf('%04d-%02d-01', $year, $period === 'mensual' ? $month : 1);
    $end = (new DateTimeImmutable($start))->modify($period === 'mensual' ? '+1 month' : '+1 year')->format('Y-m-d');
    $summary = $load === null ? null : resumenCobranzas($db, (int) $load['id'], $currency, $start, $end);
    $clients = $load === null ? [] : clientesConDeudaCobranzas($db, (int) $load['id'], $currency, $start, $end);
} catch (InvalidArgumentException $exception) {
    http_response_code(400);
    exit(e($exception->getMessage()));
} catch (PDOException $exception) {
    error_log('Smart Business tablero de cobranzas: ' . $exception->getMessage());
    http_response_code(503);
    exit('No se pudo consultar cobranzas. Verifica que el esquema esté instalado.');
}
$periodLabel = $period === 'mensual' ? $months[$month] . ' ' . $year : 'Año ' . $year;
$clientCount = count($clients);
$clientPages = max(1, (int) ceil($clientCount / 25));
$clientPage = min((int) $pageValue, $clientPages);
$visibleClients = array_slice($clients, ($clientPage - 1) * 25, 25);

portalStart('Cobranzas');
?>
<div class="clients-header">
    <?php portalBrand(); ?>
    <div><h1>Cobranzas</h1><p>Resumen y seguimiento de la cartera importada.</p></div>
</div>
<section class="collections-filters card" aria-label="Filtros de período">
    <form method="get" class="collections-filter-form">
        <fieldset class="collections-period">
            <legend>Período de la cartera</legend>
            <label><input type="radio" name="periodo" value="mensual"<?= $period === 'mensual' ? ' checked' : '' ?>><span>Mensual</span></label>
            <label><input type="radio" name="periodo" value="anual"<?= $period === 'anual' ? ' checked' : '' ?>><span>Anual</span></label>
        </fieldset>
        <label>Mes <select name="mes"><?php foreach ($months as $number => $label): ?><option value="<?= $number ?>"<?= $number === $month ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <label>Año <select name="anio"><?php for ($optionYear = $lastYear; $optionYear >= 2018; $optionYear--): ?><option value="<?= $optionYear ?>"<?= $optionYear === $year ? ' selected' : '' ?>><?= $optionYear ?></option><?php endfor; ?></select></label>
        <label>Moneda <select name="moneda"><option value="PEN"<?= $currency === 'PEN' ? ' selected' : '' ?>>Soles</option><option value="USD"<?= $currency === 'USD' ? ' selected' : '' ?>>Dólares</option></select></label>
        <?php if ($load !== null): ?><label>Carga <select name="carga"><?php foreach ($loads as $item): ?><option value="<?= (int) $item['id'] ?>"<?= (int) $item['id'] === (int) $load['id'] ? ' selected' : '' ?>><?= e($item['creado_en'] . ' — ' . $item['archivo']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
        <button type="submit">Consultar</button>
    </form>
    <p class="muted">Deudas: vencimiento (columna D), o emisión si falta. Saldos a favor y documentos sin saldo: emisión. El mes solo se utiliza para el período mensual.</p>
</section>
<?php if ($load === null): ?>
    <p class="collections-notice">Todavía no hay datos. Sube un reporte en <a href="cobros-recurrentes.php">Clientes por Cobrar</a>.</p>
<?php else: ?>
<p class="collections-notice" role="status">Período: <?= e($periodLabel) ?>. Reporte del <?= e($load['desde']) ?> al <?= e($load['hasta']) ?>, cargado el <?= e($load['creado_en']) ?>. Los saldos corresponden a esa carga; el estado de vencimiento se calcula a la fecha actual.</p>
<section class="collections-stats" aria-label="Indicadores de cobranza">
    <?php foreach (['deuda' => 'Deuda positiva', 'vencido' => 'Vencido', 'por_vencer' => 'No vencido (incluye hoy)', 'sin_vencimiento' => 'Deuda sin vencimiento', 'favor' => 'Saldos a favor', 'cargos' => 'Cargos del reporte', 'abonos' => 'Abonos del reporte'] as $key => $label): ?>
        <article class="collections-stat"><div><strong><?= e(dineroCobranzas($summary[$key], $currency)) ?></strong><span><?= e($label) ?></span></div></article>
    <?php endforeach; ?>
</section>
<section id="clientes-con-deuda" class="collections-panel collections-debt-list card">
    <h2>Clientes con deuda (<?= $clientCount ?>)</h2>
    <p>Importes positivos del período seleccionado, ordenados por deuda vencida. Los saldos a favor no se descuentan.</p>
    <?php if ($visibleClients): ?>
    <p class="recurring-scroll-hint">Desliza horizontalmente para ver todas las columnas. La búsqueda de documentos abarca toda la carga, no solo el período.</p>
    <div class="table-wrap" role="region" aria-label="Clientes con deuda" tabindex="0">
        <table class="collections-clients-table">
            <thead><tr><th>Cliente / código</th><th>Documentos</th><th>Vencido</th><th>No vencido (incluye hoy)</th><th>Sin vencimiento</th><th>Deuda positiva</th><th>Detalle</th></tr></thead>
            <tbody><?php foreach ($visibleClients as $client): ?><tr>
                <td><?= e($client['cliente_nombre']) ?><br><small><?= e($client['cliente_codigo']) ?></small></td>
                <td><?= (int) $client['documentos'] ?></td>
                <td><?= e(dineroCobranzas($client['vencido'], $currency)) ?></td>
                <td><?= e(dineroCobranzas($client['por_vencer'], $currency)) ?></td>
                <td><?= e(dineroCobranzas($client['sin_vencimiento'], $currency)) ?></td>
                <td><?= e(dineroCobranzas($client['deuda'], $currency)) ?></td>
                <td><a href="cobros-recurrentes.php?<?= e(http_build_query(['carga' => $load['id'], 'moneda' => $currency, 'buscar' => $client['cliente_codigo']])) ?>">Buscar documentos</a></td>
            </tr><?php endforeach; ?></tbody>
        </table>
    </div>
    <?php $clientQuery = ['periodo' => $period, 'mes' => $month, 'anio' => $year, 'moneda' => $currency, 'carga' => $load['id']]; ?>
    <nav class="recurring-pagination" aria-label="Páginas de clientes">
        <?php if ($clientPage > 1): ?><a href="?<?= e(http_build_query($clientQuery + ['pagina_clientes' => $clientPage - 1])) ?>#clientes-con-deuda">Anterior</a><?php endif; ?>
        <span>Página <?= $clientPage ?> de <?= $clientPages ?></span>
        <?php if ($clientPage < $clientPages): ?><a href="?<?= e(http_build_query($clientQuery + ['pagina_clientes' => $clientPage + 1])) ?>#clientes-con-deuda">Siguiente</a><?php endif; ?>
    </nav>
    <?php else: ?><p class="recurring-empty">No hay clientes con deuda positiva para estos filtros.</p><?php endif; ?>
</section>
<div class="collections-grid">
    <section class="collections-panel card">
        <h2>Cartera del período</h2>
        <p>Documentos en <?= $currency === 'PEN' ? 'soles' : 'dólares' ?>: <strong><?= (int) $summary['documentos'] ?></strong>.</p>
        <p>Los saldos negativos se muestran por separado y no se descuentan de la deuda positiva.</p>
        <a href="cobros-recurrentes.php?<?= e(http_build_query(['carga' => $load['id'], 'moneda' => $currency])) ?>">Ver documentos de la carga</a>
    </section>
    <section class="collections-panel card">
        <h2>Antigüedad de deuda vencida</h2>
        <table class="collections-breakdown"><tbody>
            <?php foreach (['atraso_1_30' => '1 a 30 días', 'atraso_31_60' => '31 a 60 días', 'atraso_61_90' => '61 a 90 días', 'atraso_mas_90' => 'Más de 90 días'] as $key => $label): ?>
                <tr><th scope="row"><?= e($label) ?></th><td><?= e(dineroCobranzas($summary[$key], $currency)) ?></td></tr>
            <?php endforeach; ?>
        </tbody></table>
    </section>
    <section class="collections-panel card">
        <h2>Actividad del robot</h2>
        <div class="collections-placeholder"><strong>Integración pendiente</strong><p>La actividad se mostrará cuando exista una fuente conectada.</p></div>
    </section>
</div>
<?php endif; ?>
<?php portalEnd(); ?>
