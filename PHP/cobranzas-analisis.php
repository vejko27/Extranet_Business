<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/cobranzas-datos.php';
exigirPermiso('Cobranzas', 'ver');

$currency = $_GET['moneda'] ?? 'PEN';
$year = $_GET['anio'] ?? date('Y');
$monthValue = $_GET['mes'] ?? date('n');
$clientCode = $_GET['cliente'] ?? '';
if (!is_string($currency) || !in_array($currency, ['PEN', 'USD'], true)
    || !is_string($year) || ($year !== 'todos'
        && (preg_match('/\A[0-9]{4}\z/', $year) !== 1 || (int) $year < 1000))
    || !is_string($monthValue) || ($monthValue !== 'todos'
        && (!ctype_digit($monthValue) || (int) $monthValue < 1 || (int) $monthValue > 12))
    || !is_string($clientCode) || mb_strlen($clientCode) > 100
) {
    http_response_code(400);
    exit('Selecciona filtros válidos. / Select valid filters.');
}

$loads = [];
$load = null;
$clientOptions = [];
$loadClientCount = 0;
$years = [];
$documents = [];
$paidDocuments = [];
$analysis = null;
try {
    $loads = cargasCobranzas($db);
    $load = cargaCobranzas($loads, $_GET['carga'] ?? null);
    if ($load !== null) {
        $loadClients = clientesCobranzas($db, (int) $load['id']);
        $loadClientCount = count($loadClients);
        $clientOptions = clientesHistoricosCobranzas($db);
        $years = aniosCobranzas($db, (int) $load['id'], $currency);
        if ($year !== 'todos' && !in_array((int) $year, $years, true)) {
            $years[] = (int) $year;
            rsort($years, SORT_NUMERIC);
        }
        $start = $year === 'todos' ? null : $year . '-01-01';
        $end = $year === 'todos' ? null : ((int) $year + 1) . '-01-01';
        if ($year !== 'todos' && $monthValue !== 'todos') {
            $start = sprintf('%04d-%02d-01', (int) $year, (int) $monthValue);
            $end = (new DateTimeImmutable($start))->modify('+1 month')->format('Y-m-d');
        }
        $documents = documentosAnalisisCobranzas(
            $db, (int) $load['id'], $currency, $start, $end, $clientCode === '' ? null : $clientCode,
            $year === 'todos' && $monthValue !== 'todos' ? (int) $monthValue : null
        );
        $allPaidDocuments = documentosPagadosCobranzas(
            $db, '1000-01-01', '9999-12-31', '', $clientCode
        );
        $paidDocuments = array_values(array_filter(
            $allPaidDocuments,
            static function (array $document) use ($year, $monthValue): bool {
                $paymentDate = (string) ($document['fecha_ingreso'] ?? '');
                return ($year === 'todos' || substr($paymentDate, 0, 4) === $year)
                    && ($monthValue === 'todos' || (int) substr($paymentDate, 5, 2) === (int) $monthValue);
            }
        ));
        $analysis = calcularAnalisisCobranzas($documents, $currency, $paidDocuments);
    }
} catch (InvalidArgumentException $exception) {
    http_response_code(400);
    exit(e($exception->getMessage()));
} catch (PDOException $exception) {
    error_log('Smart Business análisis de cobranzas: ' . $exception->getMessage());
    http_response_code(503);
    exit('No fue posible consultar el análisis de cobranzas. / Could not load collection analysis.');
}

$monthLabels = [
    1 => 'Ene / Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Abr / Apr',
    5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago / Aug',
    9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dic / Dec',
];
$agingLabels = [
    'por_vencer' => 'No vencida, incluye hoy / Not overdue, including today',
    'atraso_1_30' => 'Vencida 1–30 días / 1–30 days overdue',
    'atraso_31_60' => 'Vencida 31–60 días / 31–60 days overdue',
    'atraso_61_90' => 'Vencida 61–90 días / 61–90 days overdue',
    'atraso_91_180' => 'Vencida 91–180 días / 91–180 days overdue',
    'atraso_mas_180' => 'Vencida más de 180 días / Over 180 days overdue',
    'sin_vencimiento' => 'Sin fecha de vencimiento / No due date',
];
$money = static fn(mixed $value): string => dineroCobranzas($value, $currency);
$percent = static fn(float $part, float $total): float => $total > 0 ? $part / $total * 100 : 0.0;
$periodLabel = $year === 'todos'
    ? ($monthValue === 'todos'
        ? 'Todos los años / All years'
        : $monthLabels[(int) $monthValue] . ' de todos los años / across all years')
    : ($monthValue === 'todos'
        ? $year
        : $monthLabels[(int) $monthValue] . ' ' . $year);
$selectedClientLabel = $clientCode === '' ? 'Todos los clientes / All clients' : $clientCode;

$trendMonths = [];
if ($analysis !== null) {
    $trendMonths = array_values($analysis['meses']);
    if ($year !== 'todos' && $monthValue === 'todos') {
        $trendMonthsByKey = array_column($trendMonths, null, 'key');
        $trendMonths = [];
        for ($month = 1; $month <= 12; $month++) {
            $key = sprintf('%04d-%02d', (int) $year, $month);
            $trendMonths[] = $trendMonthsByKey[$key] ?? ['key' => $key, 'cobrado' => 0.0, 'pendiente' => 0.0];
        }
    } elseif ($monthValue !== 'todos') {
        $key = $year === 'todos' ? sprintf('%04d-%02d', (int) date('Y'), (int) $monthValue) : sprintf('%04d-%02d', (int) $year, (int) $monthValue);
        $trendMonthsByKey = array_column($trendMonths, null, 'key');
        $trendMonths = [$trendMonthsByKey[$key] ?? ['key' => $key, 'cobrado' => 0.0, 'pendiente' => 0.0]];
    } elseif (count($trendMonths) > 12) {
        $trendMonths = array_slice($trendMonths, -12);
    }
}
$maxAging = $analysis !== null ? max(1.0, ...array_values($analysis['aging'])) : 1.0;
$maxTrend = 1.0;
foreach ($trendMonths as $trendMonth) {
    $maxTrend = max($maxTrend, (float) $trendMonth['cobrado'] + (float) $trendMonth['pendiente']);
}
$pending = $analysis['pendiente'] ?? 0.0;
$overdue = $analysis['vencido'] ?? 0.0;
$currentDebt = $analysis['por_vencer'] ?? 0.0;
$noDueDate = $analysis['sin_vencimiento'] ?? 0.0;
$overdueDegrees = $pending > 0 ? $overdue / $pending * 360 : 0.0;
$currentDegrees = $pending > 0 ? $currentDebt / $pending * 360 : 0.0;
$collectionDegrees = ($analysis['tasa_cobranza'] ?? 0.0) / 100 * 360;
$overdueClients = $analysis['clientes_deuda'] ?? [];
usort($overdueClients, static function (array $a, array $b): int {
    return $b['vencido'] <=> $a['vencido']
        ?: $b['deuda'] <=> $a['deuda']
        ?: strcmp($a['cliente_nombre'], $b['cliente_nombre']);
});

portalStart('Análisis de Cobranzas / Collection Analysis');
?>
<div class="clients-header">
    <?php portalBrand(); ?>
    <div>
        <h1>Análisis de Cobranzas / Collection Analysis</h1>
        <p>Seguimiento gerencial de la cartera importada / Management overview of the imported portfolio.</p>
    </div>
</div>

<section class="card analysis-filters" aria-label="Filtros del análisis / Analysis filters">
    <form method="get" class="analysis-filter-form">
        <?php if ($load !== null): ?>
        <label>Carga / Load
            <select name="carga">
                <?php foreach ($loads as $item): ?>
                <option value="<?= (int) $item['id'] ?>"<?= (int) $item['id'] === (int) $load['id'] ? ' selected' : '' ?>><?= e($item['creado_en'] . ' — ' . $item['archivo']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php endif; ?>
        <label>Año / Year
            <select name="anio">
                <option value="todos"<?= $year === 'todos' ? ' selected' : '' ?>>Todos / All</option>
                <?php foreach ($years as $optionYear): ?><option value="<?= (int) $optionYear ?>"<?= $year === (string) $optionYear ? ' selected' : '' ?>><?= (int) $optionYear ?></option><?php endforeach; ?>
            </select>
        </label>
        <label>Mes / Month
            <select name="mes">
                <option value="todos"<?= $monthValue === 'todos' ? ' selected' : '' ?>>Todos / All</option>
                <?php foreach ($monthLabels as $number => $label): ?><option value="<?= $number ?>"<?= $monthValue !== 'todos' && $number === (int) $monthValue ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
            </select>
        </label>
        <label>Moneda / Currency
            <select name="moneda">
                <option value="PEN"<?= $currency === 'PEN' ? ' selected' : '' ?>>Soles (PEN)</option>
                <option value="USD"<?= $currency === 'USD' ? ' selected' : '' ?>>Dólares (USD)</option>
            </select>
        </label>
        <label>Cliente / Client
            <select name="cliente">
                <option value="">Todos los clientes / All clients</option>
                <?php if ($clientCode !== '' && !in_array($clientCode, array_column($clientOptions, 'cliente_codigo'), true)): ?>
                <option value="<?= e($clientCode) ?>" selected><?= e($clientCode) ?> (sin datos / no data)</option>
                <?php endif; ?>
                <?php foreach ($clientOptions as $client): ?>
                <option value="<?= e($client['cliente_codigo']) ?>"<?= $clientCode === $client['cliente_codigo'] ? ' selected' : '' ?>><?= e($client['cliente_nombre'] . ' (' . $client['cliente_codigo'] . ')') ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="submit">Actualizar / Refresh</button>
    </form>
</section>

<?php if ($load === null): ?>
<p class="collections-notice">Todavía no hay datos de cobranzas. Sube una cartera en <a href="cobros-recurrentes.php">Clientes por Cobrar</a>. / No collection data is available yet.</p>
<?php else: ?>
<div class="analysis-context">
    <strong><?= e($periodLabel) ?> · <?= $currency ?> · <?= e($selectedClientLabel) ?></strong>
    <span>Reporte / Report: <?= e($load['desde']) ?> → <?= e($load['hasta']) ?> · Carga / Load: <?= e($load['creado_en']) ?></span>
    <span>El pendiente proviene de la carga seleccionada; lo cobrado usa la fecha de ingreso en banco, igual que el reporte de pagos. / Outstanding uses the selected load; collected uses bank receipt dates, matching the payments report.</span>
</div>

<section class="analysis-kpis" aria-label="Indicadores principales / Main indicators">
    <article class="analysis-kpi analysis-kpi-blue"><span aria-hidden="true">$</span><div><h2>Cartera / Portfolio</h2><strong><?= e($money($analysis['cartera'])) ?></strong><small>Saldo positivo pagado + pendiente / Paid + outstanding positive balance</small></div></article>
    <article class="analysis-kpi analysis-kpi-green"><span aria-hidden="true">✓</span><div><h2>Cobrado / Collected</h2><strong><?= e($money($analysis['cobrado'])) ?></strong><small>Fecha de ingreso en banco / Bank receipt date · <?= (int) $analysis['documentos_cobrados'] ?> partidas / items</small></div></article>
    <article class="analysis-kpi analysis-kpi-orange"><span aria-hidden="true">↗</span><div><h2>Saldo pendiente / Outstanding</h2><strong><?= e($money($analysis['pendiente'])) ?></strong><small><?= (int) $analysis['documentos'] ?> documentos / documents</small></div></article>
    <article class="analysis-kpi analysis-kpi-red"><span aria-hidden="true">!</span><div><h2>Saldo vencido / Overdue</h2><strong><?= e($money($analysis['vencido'])) ?></strong><small><?= number_format($percent($overdue, $pending), 1) ?>% del pendiente / of outstanding</small></div></article>
    <article class="analysis-kpi analysis-kpi-teal"><span aria-hidden="true">♟</span><div><h2>Clientes en carga / Clients in load</h2><strong><?= $loadClientCount ?></strong><small><?= (int) $analysis['clientes'] ?> con deuda positiva <?= $currency ?> / with positive <?= $currency ?> debt</small></div></article>
    <article class="analysis-kpi analysis-kpi-purple"><span aria-hidden="true">▦</span><div><h2>Documentos / Documents</h2><strong><?= (int) $analysis['documentos'] ?></strong><small><?= (int) $analysis['documentos_cobrados'] ?> marcados pagados / marked paid</small></div></article>
    <article class="analysis-kpi analysis-kpi-gold"><span aria-hidden="true">◷</span><div><h2>Días de mora / Overdue days</h2><strong><?= number_format($analysis['dias_promedio'], 1) ?></strong><small>Promedio ponderado / Weighted average</small></div></article>
</section>

<div class="analysis-grid">
    <section class="analysis-panel analysis-aging" aria-labelledby="analysis-aging-title">
        <div class="analysis-panel-heading">
            <h2 id="analysis-aging-title">Antigüedad de la cartera / Aging receivables</h2>
            <span><?= e($money($pending)) ?></span>
        </div>
        <p>Distribución del saldo pendiente según vencimiento / Outstanding balance by due date.</p>
        <div class="analysis-aging-table">
            <?php foreach ($agingLabels as $key => $label): ?>
            <div class="analysis-aging-row">
                <span><?= e($label) ?></span>
                <div class="analysis-aging-bar"><i style="width: <?= number_format(((float) $analysis['aging'][$key] / $maxAging) * 100, 2, '.', '') ?>%"></i></div>
                <strong><?= e($money($analysis['aging'][$key])) ?></strong>
                <small><?= number_format($percent((float) $analysis['aging'][$key], $pending), 1) ?>%</small>
            </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="analysis-panel analysis-overdue-clients" aria-labelledby="analysis-clients-title">
        <div class="analysis-panel-heading">
            <h2 id="analysis-clients-title">Clientes con mayor mora / Most overdue clients</h2>
            <a href="cobranzas.php?<?= e(http_build_query(['carga' => $load['id'], 'anio' => $year, 'moneda' => $currency, 'cliente' => $clientCode])) ?>">Ver cartera / View portfolio</a>
        </div>
        <div class="table-wrap">
            <table class="analysis-clients-table">
                <thead><tr><th>#</th><th>Cliente / Client</th><th>Saldo / Balance</th><th>Vencido / Overdue</th><th>Antigüedad / Aging</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($overdueClients, 0, 5) as $index => $client): ?>
                <tr>
                    <td><?= $index + 1 ?></td>
                    <td><strong><?= e($client['cliente_nombre']) ?></strong><small><?= e($client['cliente_codigo']) ?></small></td>
                    <td><?= e($money($client['deuda'])) ?></td>
                    <td class="analysis-overdue-amount"><?= e($money($client['vencido'])) ?></td>
                    <td><span class="analysis-badge analysis-badge-<?= $percent((float) $client['vencido'], (float) $client['deuda']) >= 50 ? 'danger' : 'normal' ?>"><?= number_format($percent((float) $client['vencido'], (float) $client['deuda']), 1) ?>%</span></td>
                </tr>
                <?php endforeach; ?>
                <?php if (!$overdueClients): ?><tr><td colspan="5">No hay deuda pendiente / No outstanding debt.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="analysis-panel" aria-labelledby="analysis-income-title">
        <div class="analysis-panel-heading"><h2 id="analysis-income-title">Cobranza del período / Period collection</h2></div>
        <div class="analysis-donut-layout">
            <div class="analysis-collection-donut<?= $analysis['cartera'] <= 0 ? ' analysis-donut-empty' : '' ?>" style="--collected: <?= number_format($collectionDegrees, 3, '.', '') ?>deg" role="img" aria-label="Cobrado <?= e($money($analysis['cobrado'])) ?>; pendiente <?= e($money($pending)) ?>">
                <span><strong><?= number_format($analysis['tasa_cobranza'], 1) ?>%</strong><small>Cobrado / Collected</small></span>
            </div>
            <dl class="analysis-legend">
                <div><dt><i class="analysis-dot-green"></i>Cobrado / Collected</dt><dd><?= e($money($analysis['cobrado'])) ?></dd></div>
                <div><dt><i class="analysis-dot-blue"></i>Pendiente / Outstanding</dt><dd><?= e($money($pending)) ?></dd></div>
                <div><dt><i class="analysis-dot-gray"></i>Saldo a favor / Credit balance</dt><dd><?= e($money($analysis['saldo_favor'])) ?></dd></div>
            </dl>
        </div>
    </section>

    <section class="analysis-panel" aria-labelledby="analysis-aging-shape-title">
        <div class="analysis-panel-heading"><h2 id="analysis-aging-shape-title">Composición del pendiente / Outstanding mix</h2></div>
        <div class="analysis-composition">
            <div class="analysis-composition-donut<?= $pending <= 0 ? ' analysis-donut-empty' : '' ?>" style="--overdue: <?= number_format($overdueDegrees, 3, '.', '') ?>deg; --current: <?= number_format($currentDegrees, 3, '.', '') ?>deg" role="img">
                <span><strong><?= e($money($pending)) ?></strong><small>Total pendiente / Total outstanding</small></span>
            </div>
            <ul class="analysis-composition-list">
                <li><i class="analysis-dot-red"></i><span>Vencido / Overdue</span><strong><?= number_format($percent($overdue, $pending), 1) ?>%</strong></li>
                <li><i class="analysis-dot-blue"></i><span>No vencido / Current</span><strong><?= number_format($percent($currentDebt, $pending), 1) ?>%</strong></li>
                <li><i class="analysis-dot-gold"></i><span>Sin fecha / No due date</span><strong><?= number_format($percent($noDueDate, $pending), 1) ?>%</strong></li>
            </ul>
        </div>
    </section>

    <section class="analysis-panel analysis-trend" aria-labelledby="analysis-trend-title">
        <div class="analysis-panel-heading">
            <h2 id="analysis-trend-title">Evolución de la cartera / Portfolio trend</h2>
            <span>Cobrado por ingreso en banco; pendiente por vencimiento / Collected by bank date; outstanding by due date</span>
        </div>
        <div class="analysis-chart-legend"><span><i class="analysis-dot-green"></i>Cobrado / Collected</span><span><i class="analysis-dot-blue"></i>Pendiente / Outstanding</span></div>
        <div class="analysis-trend-bars" role="img" aria-label="Cobrado y pendiente por mes / Collected and outstanding by month">
            <?php foreach ($trendMonths as $trendMonth):
                $monthNumber = (int) substr($trendMonth['key'], 5, 2);
                $trendTotal = (float) $trendMonth['cobrado'] + (float) $trendMonth['pendiente'];
            ?>
            <div class="analysis-trend-month" title="<?= e($trendMonth['key'] . ': ' . $money($trendMonth['cobrado']) . ' cobrado / collected, ' . $money($trendMonth['pendiente']) . ' pendiente / outstanding') ?>">
                <div><i class="analysis-trend-collected" style="height: <?= number_format((float) $trendMonth['cobrado'] / $maxTrend * 100, 2, '.', '') ?>%"></i><i class="analysis-trend-pending" style="height: <?= number_format((float) $trendMonth['pendiente'] / $maxTrend * 100, 2, '.', '') ?>%"></i></div>
                <small><?= e($monthLabels[$monthNumber] ?? $trendMonth['key']) ?></small>
                <span class="sr-only"><?= e($money($trendTotal)) ?></span>
            </div>
            <?php endforeach; ?>
            <?php if (!$trendMonths): ?><p class="analysis-empty">Sin datos para mostrar / No data to display.</p><?php endif; ?>
        </div>
    </section>

    <aside class="analysis-panel analysis-alerts" aria-labelledby="analysis-alerts-title">
        <div class="analysis-panel-heading"><h2 id="analysis-alerts-title">Indicadores clave / Key indicators</h2></div>
        <ul>
            <li class="<?= $percent($overdue, $pending) >= 40 ? 'analysis-alert-danger' : 'analysis-alert-success' ?>">
                <span aria-hidden="true"><?= $percent($overdue, $pending) >= 40 ? '!' : '✓' ?></span>
                <div><strong>Tasa de mora / Overdue rate: <?= number_format($percent($overdue, $pending), 1) ?>%</strong><small><?= e($money($overdue)) ?> del saldo pendiente está vencido / of outstanding is overdue.</small></div>
            </li>
            <li class="<?= $analysis['dias_promedio'] > 30 ? 'analysis-alert-danger' : 'analysis-alert-warning' ?>">
                <span aria-hidden="true">◷</span>
                <div><strong><?= number_format($analysis['dias_promedio'], 1) ?> días promedio / average days</strong><small>La antigüedad máxima es <?= (int) $analysis['dias_maximos'] ?> días / Maximum aging is <?= (int) $analysis['dias_maximos'] ?> days.</small></div>
            </li>
            <li class="<?= $analysis['concentracion'] > 30 ? 'analysis-alert-warning' : 'analysis-alert-success' ?>">
                <span aria-hidden="true">♟</span>
                <div><strong>Concentración / Concentration: <?= number_format($analysis['concentracion'], 1) ?>%</strong><small>Porcentaje del pendiente concentrado en el cliente principal / Largest client's share of outstanding.</small></div>
            </li>
            <li class="analysis-alert-neutral">
                <span aria-hidden="true">i</span>
                <div><strong><?= e($money($analysis['sin_vencimiento'])) ?> sin fecha / without date</strong><small>Revise estos documentos para completar su vencimiento / Review these documents and complete due dates.</small></div>
            </li>
        </ul>
    </aside>
</div>
<?php endif; ?>
<?php portalEnd(); ?>
