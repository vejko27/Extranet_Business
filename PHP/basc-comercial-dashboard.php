<?php
declare(strict_types=1);

if (!isset($clients, $questions)) {
    http_response_code(404);
    exit;
}

$bascYears = [];
foreach ($clients as $client) {
    if (!empty($client['fecha_registro'])) {
        $year = substr((string) $client['fecha_registro'], 0, 4);
        $bascYears[$year] = $year;
    }
}
rsort($bascYears, SORT_NUMERIC);

$dashboardYearInput = is_string($_GET['dashboard_year'] ?? null) ? $_GET['dashboard_year'] : '';
$dashboardYear = null;
if ($dashboardYearInput !== '' && ctype_digit($dashboardYearInput) && in_array($dashboardYearInput, $bascYears, true)) {
    $dashboardYear = (int) $dashboardYearInput;
}

$selectedClients = $dashboardYear === null
    ? $clients
    : array_values(array_filter(
        $clients,
        static fn (array $client): bool => !empty($client['fecha_registro'])
            && substr((string) $client['fecha_registro'], 0, 4) === (string) $dashboardYear
    ));
$classifications = ['no_critico' => 0, 'sin_clasificar' => 0, 'critico' => 0];
$criteriaCounts = array_fill_keys(array_keys($questions), 0);
foreach ($selectedClients as $client) {
    $classification = criticidadBasc($client);
    $classifications[$classification['key']]++;
    foreach (array_keys($questions) as $key) {
        if (($client[$key] ?? '') === 'si') {
            $criteriaCounts[$key]++;
        }
    }
}

$total = count($selectedClients);
$totalDivisor = max(1, $total);
$monthStart = $dashboardYear === null
    ? (new DateTimeImmutable('now'))->modify('first day of this month')->modify('-11 months')
    : (new DateTimeImmutable())->setDate($dashboardYear, 1, 1)->setTime(0, 0);
$months = [];
$monthLabels = [1 => 'Ene', 2 => 'Feb', 3 => 'Mar', 4 => 'Abr', 5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dic'];
for ($index = 0; $index < 12; $index++) {
    $date = $monthStart->modify('+' . $index . ' months');
    $months[$date->format('Y-m')] = [
        'key' => $date->format('Y-m'),
        'number' => (int) $date->format('n'),
        'no_critico' => 0,
        'sin_clasificar' => 0,
        'critico' => 0,
    ];
}
$withoutDate = 0;
foreach ($selectedClients as $client) {
    $monthKey = !empty($client['fecha_registro']) ? substr((string) $client['fecha_registro'], 0, 7) : '';
    if (isset($months[$monthKey])) {
        $months[$monthKey][criticidadBasc($client)['key']]++;
    } elseif ($monthKey === '') {
        $withoutDate++;
    }
}
$maxMonthlyValue = 1;
foreach ($months as $month) {
    $maxMonthlyValue = max(
        $maxMonthlyValue,
        $month['no_critico'] + $month['sin_clasificar'] + $month['critico']
    );
}
$notCriticalDegrees = $classifications['no_critico'] / $totalDivisor * 360;
$evaluationDegrees = $classifications['sin_clasificar'] / $totalDivisor * 360;
$criterionLabels = [
    'cadena_suministro' => 'Cadena de comercio internacional',
    'contacto_mercaderia' => 'Contacto o información de mercadería',
    'menos_dos_anos' => 'Empresa con menos de dos años',
    'sin_certificacion' => 'Sin certificación BASC, OEA o ISO 28000',
    'sin_historial' => 'Sin buen historial crediticio y financiero',
];
?>
<section class="basc-dashboard" aria-labelledby="basc-dashboard-title" data-dashboard-year="<?= $dashboardYear ?? '' ?>">
    <div class="clients-dashboard-heading">
        <div>
            <p class="eyebrow">BASC - Comercial</p>
            <h2 id="basc-dashboard-title">Dashboard de criticidad / Criticality dashboard</h2>
            <p>Clientes homologados evaluados según la matriz actual / Approved clients evaluated with the current matrix</p>
        </div>
        <form class="clients-dashboard-period" method="get">
            <label for="basc-dashboard-year">Período / Period</label>
            <select id="basc-dashboard-year" name="dashboard_year">
                <option value="" <?= $dashboardYear === null ? 'selected' : '' ?>>Todos / All</option>
                <?php foreach ($bascYears as $year): ?>
                    <option value="<?= e($year) ?>" <?= $dashboardYear === (int) $year ? 'selected' : '' ?>><?= e($year) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit">Aplicar / Apply</button>
        </form>
    </div>
    <div class="basc-dashboard-kpis">
        <button type="button" class="clients-kpi clients-kpi-total" data-client-filter="total" data-client-filter-label="Todos los evaluados / All evaluated">
            <span class="clients-kpi-icon" aria-hidden="true">♟</span>
            <div><h3>Total evaluados / Total evaluated</h3><strong><?= $total ?></strong></div>
        </button>
        <button type="button" class="clients-kpi clients-kpi-approved" data-client-filter="classification" data-client-classification="no_critico" data-client-filter-label="No críticos / Not critical">
            <span class="clients-kpi-icon" aria-hidden="true">✓</span>
            <div><h3>No críticos / Not critical</h3><strong><?= $classifications['no_critico'] ?></strong><small><?= number_format($classifications['no_critico'] / $totalDivisor * 100, 1) ?>%</small></div>
        </button>
        <button type="button" class="clients-kpi clients-kpi-pending" data-client-filter="classification" data-client-classification="sin_clasificar" data-client-filter-label="En evaluación / Under evaluation">
            <span class="clients-kpi-icon" aria-hidden="true">◷</span>
            <div><h3>En evaluación / Under evaluation</h3><strong><?= $classifications['sin_clasificar'] ?></strong><small><?= number_format($classifications['sin_clasificar'] / $totalDivisor * 100, 1) ?>%</small></div>
        </button>
        <button type="button" class="clients-kpi clients-kpi-observed" data-client-filter="classification" data-client-classification="critico" data-client-filter-label="Críticos / Critical">
            <span class="clients-kpi-icon" aria-hidden="true">!</span>
            <div><h3>Críticos / Critical</h3><strong><?= $classifications['critico'] ?></strong><small><?= number_format($classifications['critico'] / $totalDivisor * 100, 1) ?>%</small></div>
        </button>
    </div>
    <div class="basc-dashboard-charts">
        <article class="clients-dashboard-panel">
            <h3>Distribución por criticidad / Criticality distribution</h3>
            <div class="clients-status-content">
                <div class="clients-donut<?= $total === 0 ? ' clients-donut-empty' : '' ?>" role="img"
                    aria-label="No críticos: <?= $classifications['no_critico'] ?>. En evaluación: <?= $classifications['sin_clasificar'] ?>. Críticos: <?= $classifications['critico'] ?>."
                    style="--approved: <?= number_format($notCriticalDegrees, 3, '.', '') ?>deg; --pending: <?= number_format($evaluationDegrees, 3, '.', '') ?>deg">
                    <span><strong><?= $total ?></strong><small>Clientes / Clients</small></span>
                </div>
                <ul class="clients-chart-legend">
                    <li><button type="button" data-client-filter="classification" data-client-classification="no_critico" data-client-filter-label="No críticos / Not critical"><i class="clients-dot-approved"></i><span>No críticos / Not critical</span><strong><?= $classifications['no_critico'] ?></strong></button></li>
                    <li><button type="button" data-client-filter="classification" data-client-classification="sin_clasificar" data-client-filter-label="En evaluación / Under evaluation"><i class="clients-dot-pending"></i><span>En evaluación / Under evaluation</span><strong><?= $classifications['sin_clasificar'] ?></strong></button></li>
                    <li><button type="button" data-client-filter="classification" data-client-classification="critico" data-client-filter-label="Críticos / Critical"><i class="clients-dot-observed"></i><span>Críticos / Critical</span><strong><?= $classifications['critico'] ?></strong></button></li>
                </ul>
            </div>
        </article>
        <article class="clients-dashboard-panel">
            <h3>Tendencia de criticidad / Criticality trend</h3>
            <div class="clients-chart-legend-inline">
                <span><i class="clients-dot-approved"></i>No críticos</span>
                <span><i class="clients-dot-pending"></i>En evaluación</span>
                <span><i class="clients-dot-observed"></i>Críticos</span>
            </div>
            <div class="basc-trend">
                <?php foreach ($months as $month): ?>
                    <?php $monthTotal = $month['no_critico'] + $month['sin_clasificar'] + $month['critico']; ?>
                    <button type="button" class="basc-trend-month" data-client-filter="month" data-client-month="<?= e($month['key']) ?>" data-client-filter-label="Registrados en <?= e($monthLabels[$month['number']]) ?>" title="<?= e($monthLabels[$month['number']]) ?>: <?= $monthTotal ?> clientes">
                        <span class="basc-trend-stack">
                            <i class="basc-trend-critical" style="height: <?= number_format($month['critico'] / $maxMonthlyValue * 100, 2, '.', '') ?>%"></i>
                            <i class="basc-trend-evaluation" style="height: <?= number_format($month['sin_clasificar'] / $maxMonthlyValue * 100, 2, '.', '') ?>%"></i>
                            <i class="basc-trend-safe" style="height: <?= number_format($month['no_critico'] / $maxMonthlyValue * 100, 2, '.', '') ?>%"></i>
                        </span>
                        <small><?= e($monthLabels[$month['number']]) ?></small>
                    </button>
                <?php endforeach; ?>
            </div>
            <?php if ($withoutDate > 0): ?><p class="clients-chart-note"><?= $withoutDate ?> sin fecha / without date; excluidos de la tendencia / excluded from trend.</p><?php endif; ?>
        </article>
        <article class="clients-dashboard-panel basc-criteria-panel">
            <h3>Criterios de evaluación (5)</h3>
            <ol class="basc-criteria-list">
                <?php foreach ($questions as $key => $question): ?>
                    <li>
                        <span><strong><?= array_search($key, array_keys($questions), true) + 1 ?></strong><?= e($criterionLabels[$key]) ?></span>
                        <small><?= $criteriaCounts[$key] ?> / <?= $total ?> «Sí»</small>
                    </li>
                <?php endforeach; ?>
            </ol>
        </article>
    </div>
</section>
