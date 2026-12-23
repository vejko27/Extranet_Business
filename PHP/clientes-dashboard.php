<?php
declare(strict_types=1);

if (!isset($clients)) {
    http_response_code(404);
    exit;
}

$availableYears = [];
foreach ($clients as $dashboardClient) {
    if (!empty($dashboardClient['fecha_registro'])) {
        $dashboardYear = substr((string) $dashboardClient['fecha_registro'], 0, 4);
        $availableYears[$dashboardYear] = $dashboardYear;
    }
}
rsort($availableYears, SORT_NUMERIC);

$dashboardYearInput = is_string($_GET['dashboard_year'] ?? null) ? $_GET['dashboard_year'] : '';
$dashboardYear = null;
if ($dashboardYearInput !== '' && ctype_digit($dashboardYearInput) && in_array($dashboardYearInput, $availableYears, true)) {
    $dashboardYear = (int) $dashboardYearInput;
}
$dashboardReference = new DateTimeImmutable('now');
$dashboard = clientDashboardData($clients, $dashboardYear, $dashboardReference);
$dashboardTotal = max(1, $dashboard['total']);
$homologated = $dashboard['statuses']['homologado'];
$pending = $dashboard['statuses']['pendiente'];
$unspecified = $dashboard['statuses']['sin_indicar'];
$monthLabels = [1 => 'Ene / Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Abr / Apr', 5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago / Aug', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dic / Dec'];
$dashboardTypes = [
    ['key' => 'nacional', 'label' => 'Nacional / Domestic'],
    ['key' => 'exterior', 'label' => 'Exterior / International'],
    ['key' => 'sin_indicar', 'label' => 'Sin indicar / Unspecified'],
];
$maxMonthlyValue = 1;
foreach ($dashboard['months'] as $month) {
    $maxMonthlyValue = max($maxMonthlyValue, $month['accumulated'], $month['new']);
}
$homologatedDegrees = $dashboard['total'] > 0 ? $homologated / $dashboardTotal * 360 : 0;
$pendingDegrees = $dashboard['total'] > 0 ? $pending / $dashboardTotal * 360 : 0;

?>
<section class="clients-dashboard" aria-labelledby="clients-dashboard-title" data-dashboard-year="<?= $dashboardYear ?? '' ?>">
    <div class="clients-dashboard-heading">
        <div>
            <p class="eyebrow">Área Comercial / Commercial Area</p>
            <h2 id="clients-dashboard-title">Dashboard de clientes / Client dashboard</h2>
            <p>Gestión y control de clientes actuales / Current client management and control</p>
        </div>
        <form class="clients-dashboard-period" method="get">
            <label for="clients-dashboard-year">Período / Period</label>
            <select id="clients-dashboard-year" name="dashboard_year">
                <option value="" <?= $dashboardYear === null ? 'selected' : '' ?>>Todos / All</option>
                <?php foreach ($availableYears as $year): ?>
                    <option value="<?= e($year) ?>" <?= $dashboardYear === (int) $year ? 'selected' : '' ?>><?= e($year) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit">Aplicar / Apply</button>
        </form>
    </div>

    <div class="clients-dashboard-kpis">
        <button type="button" class="clients-kpi clients-kpi-total" data-client-filter="total" data-client-filter-label="Todos los clientes / All clients">
            <span class="clients-kpi-icon" aria-hidden="true">♟</span>
            <div><h3>Total de clientes / Total clients</h3><strong><?= $dashboard['total'] ?></strong></div>
        </button>
        <button type="button" class="clients-kpi clients-kpi-approved" data-client-filter="state" data-client-state="homologado" data-client-filter-label="Homologados / Approved">
            <span class="clients-kpi-icon" aria-hidden="true">✓</span>
            <div><h3>Homologados / Approved</h3><strong><?= $homologated ?></strong><small><?= number_format($homologated / $dashboardTotal * 100, 1) ?>%</small></div>
        </button>
        <button type="button" class="clients-kpi clients-kpi-pending" data-client-filter="state" data-client-state="pendiente" data-client-filter-label="Pendientes / Pending">
            <span class="clients-kpi-icon" aria-hidden="true">◷</span>
            <div><h3>Pendientes / Pending</h3><strong><?= $pending ?></strong><small><?= number_format($pending / $dashboardTotal * 100, 1) ?>%</small></div>
        </button>
        <button type="button" class="clients-kpi clients-kpi-observed" data-client-filter="state" data-client-state="sin_indicar" data-client-filter-label="Sin indicar / Unspecified">
            <span class="clients-kpi-icon" aria-hidden="true">!</span>
            <div><h3>Sin indicar / Unspecified</h3><strong><?= $unspecified ?></strong><small><?= number_format($unspecified / $dashboardTotal * 100, 1) ?>%</small></div>
        </button>
    </div>

    <div class="clients-dashboard-charts">
        <article class="clients-dashboard-panel clients-status-panel">
            <h3>Clientes por estado / Clients by status</h3>
            <div class="clients-status-content">
                <div class="clients-donut<?= $dashboard['total'] === 0 ? ' clients-donut-empty' : '' ?>" role="img"
                    aria-label="Homologados: <?= $homologated ?>. Pendientes: <?= $pending ?>. Sin indicar: <?= $unspecified ?>."
                    style="--approved: <?= number_format($homologatedDegrees, 3, '.', '') ?>deg; --pending: <?= number_format($pendingDegrees, 3, '.', '') ?>deg">
                    <span><strong><?= $dashboard['total'] ?></strong><small>Clientes / Clients</small></span>
                </div>
                <ul class="clients-chart-legend">
                    <li><button type="button" data-client-filter="state" data-client-state="homologado" data-client-filter-label="Homologados / Approved"><i class="clients-dot-approved"></i><span>Homologados / Approved</span><strong><?= $homologated ?></strong></button></li>
                    <li><button type="button" data-client-filter="state" data-client-state="pendiente" data-client-filter-label="Pendientes / Pending"><i class="clients-dot-pending"></i><span>Pendientes / Pending</span><strong><?= $pending ?></strong></button></li>
                    <li><button type="button" data-client-filter="state" data-client-state="sin_indicar" data-client-filter-label="Sin indicar / Unspecified"><i class="clients-dot-observed"></i><span>Sin indicar / Unspecified</span><strong><?= $unspecified ?></strong></button></li>
                </ul>
            </div>
        </article>

        <article class="clients-dashboard-panel clients-evolution-panel">
            <h3>Evolución de clientes registrados / Registered client trend</h3>
            <div class="clients-chart-legend-inline" aria-hidden="true">
                <span><i class="clients-dot-approved"></i>Acumulados / Cumulative</span>
                <span><i class="clients-dot-new"></i>Nuevos / New</span>
            </div>
            <div class="clients-bars" role="img" aria-label="Acumulados y nuevos clientes por mes en el período seleccionado.">
                <?php foreach ($dashboard['months'] as $month): ?>
                    <div class="clients-bar-month" role="button" tabindex="0"
                        data-client-filter="month" data-client-month="<?= e($month['key']) ?>"
                        data-client-filter-label="Registrados en <?= e($monthLabels[$month['month_number']]) ?>">
                        <div class="clients-bar-values">
                            <span class="clients-bar-accumulated" style="height: <?= number_format($month['accumulated'] / $maxMonthlyValue * 100, 2, '.', '') ?>%"
                                title="<?= $monthLabels[$month['month_number']] ?>: <?= $month['accumulated'] ?> acumulados"></span>
                            <span class="clients-bar-new" style="height: <?= number_format($month['new'] / $maxMonthlyValue * 100, 2, '.', '') ?>%"
                                title="<?= $monthLabels[$month['month_number']] ?>: <?= $month['new'] ?> nuevos"></span>
                        </div>
                        <small><?= e($monthLabels[$month['month_number']]) ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
            <p class="clients-chart-note">
                <?= $dashboard['without_date'] > 0
                    ? $dashboard['without_date'] . ' sin fecha / without date; no incluidos en la evolución / excluded from trend.'
                    : 'Datos basados en la fecha actual de registro / Based on current registration dates.' ?>
            </p>
        </article>

        <article class="clients-dashboard-panel clients-types-panel">
            <h3>Clientes por tipo / Clients by type</h3>
            <div class="clients-type-list">
                <?php foreach ($dashboardTypes as $type): ?>
                    <?php $typeCount = $dashboard['types'][$type['key']]; ?>
                    <button type="button" class="clients-type-item" data-client-filter="type"
                        data-client-type="<?= e($type['key']) ?>" data-client-filter-label="<?= e($type['label']) ?>">
                        <div><span><?= e($type['label']) ?></span><strong><?= $typeCount ?> (<?= number_format($typeCount / $dashboardTotal * 100, 1) ?>%)</strong></div>
                        <div class="clients-progress"><span style="width: <?= number_format($typeCount / $dashboardTotal * 100, 2, '.', '') ?>%"></span></div>
                    </button>
                <?php endforeach; ?>
            </div>
        </article>
    </div>
</section>
