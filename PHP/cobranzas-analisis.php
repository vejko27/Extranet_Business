<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/cobranzas-datos.php';
exigirPermiso('Cobranzas', 'ver');

$isSystemAdmin = (int) $_SESSION['rol_id'] === 1;
$alertNotice = '';
$alertError = '';
if ($isSystemAdmin && isset($_SESSION['cobranzas_alerta_aviso'])) {
    $alertNotice = (string) $_SESSION['cobranzas_alerta_aviso'];
    unset($_SESSION['cobranzas_alerta_aviso']);
}
if ($isSystemAdmin && isset($_SESSION['cobranzas_alerta_error'])) {
    $alertError = (string) $_SESSION['cobranzas_alerta_error'];
    unset($_SESSION['cobranzas_alerta_error']);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isSystemAdmin) {
        http_response_code(403);
        exit('Acceso denegado.');
    }
    if (($_POST['accion'] ?? '') !== 'enviar_alerta_cobranzas') {
        http_response_code(400);
        exit('Acción no válida.');
    }
    if (!validCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('La sesión del formulario ha vencido.');
    }
    require_once __DIR__ . '/PHP_MAILER_COBRANZAS/funciones.php';
    try {
        $mailConfig = configuracionAlertasCobranzas();
        date_default_timezone_set($mailConfig['time_zone']);
        $today = new DateTimeImmutable('today');
        $result = procesarAlertaSemanalCobranzas($db, $mailConfig, $today);
        $_SESSION['cobranzas_alerta_aviso'] = match ($result['estado']) {
            'enviado' => 'Alerta enviada a ' . implode(', ', $mailConfig['recipient_emails'])
                . ': ' . $result['clientes'] . ' clientes y ' . $result['documentos'] . ' documentos.',
            'procesado' => 'La alerta de esta semana ya fue procesada. No se envió un duplicado.',
            'sin_clientes' => 'No hay clientes vencidos. La semana quedó registrada sin envío.',
            default => 'No hay una carga de cobranzas para enviar.',
        };
    } catch (Throwable $exception) {
        error_log('Smart Business alerta manual de Cobranzas: ' . $exception->getMessage());
        $_SESSION['cobranzas_alerta_error'] = 'No se pudo enviar la alerta. Revisa la configuración y el registro del servidor.';
    }
    $queryString = $_SERVER['QUERY_STRING'] ?? '';
    header('Location: cobranzas-analisis.php' . ($queryString !== '' ? '?' . $queryString : ''), true, 303);
    exit;
}

$currency = $_GET['moneda'] ?? 'PEN';
$year = $_GET['anio'] ?? date('Y');
$monthValue = $_GET['mes'] ?? date('n');
$clientCode = $_GET['cliente'] ?? '';
$potentialLevel = $_GET['nivel_potencial'] ?? 'todos';
if (!is_string($currency) || !in_array($currency, ['PEN', 'USD'], true)
    || !is_string($year) || ($year !== 'todos'
        && (preg_match('/\A[0-9]{4}\z/', $year) !== 1 || (int) $year < 1000))
    || !is_string($monthValue) || ($monthValue !== 'todos'
        && (!ctype_digit($monthValue) || (int) $monthValue < 1 || (int) $monthValue > 12))
    || !is_string($clientCode) || mb_strlen($clientCode) > 100
    || !is_string($potentialLevel) || !in_array($potentialLevel, ['todos', 'alto', 'medio', 'bajo'], true)
) {
    http_response_code(400);
    exit('Selecciona filtros válidos.');
}

$loads = [];
$load = null;
$clientOptions = [];
$loadClientCount = 0;
$years = [];
$documents = [];
$paidDocuments = [];
$analysis = null;
$weeklyAlert = null;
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
    if ($isSystemAdmin) {
        try {
            require_once __DIR__ . '/PHP_MAILER_COBRANZAS/funciones.php';
            $mailConfig = configuracionAlertasCobranzas();
            $mailTimezone = new DateTimeZone($mailConfig['time_zone']);
            $weekStart = (new DateTimeImmutable('today', $mailTimezone))->modify('monday this week')->format('Y-m-d');
            $alertStatement = $db->prepare('SELECT clientes, documentos, destinatarios, enviado, enviado_en
                FROM cobranzas_alertas_email WHERE semana_inicio = ?');
            $alertStatement->execute([$weekStart]);
            $weeklyAlert = $alertStatement->fetch() ?: [
                'clientes' => 0,
                'documentos' => 0,
                'destinatarios' => implode(',', $mailConfig['recipient_emails']),
                'enviado' => 0,
                'enviado_en' => null,
            ];
            $weeklyAlert['time_zone'] = $mailConfig['time_zone'];
        } catch (Throwable $exception) {
            error_log('Smart Business estado de alertas de Cobranzas: ' . $exception->getMessage());
            $weeklyAlert = ['clientes' => 0, 'documentos' => 0, 'destinatarios' => 'Sin configurar', 'enviado' => 0, 'enviado_en' => null, 'time_zone' => 'America/Lima', 'error' => true];
            $alertError = 'La configuración privada del correo no está disponible o no es válida.';
        }
    }
} catch (InvalidArgumentException $exception) {
    http_response_code(400);
    exit(e($exception->getMessage()));
} catch (PDOException $exception) {
    error_log('Smart Business análisis de cobranzas: ' . $exception->getMessage());
    http_response_code(503);
    exit('No fue posible consultar el análisis de cobranzas.');
}

$monthLabels = [
    1 => 'Ene', 2 => 'Feb', 3 => 'Mar', 4 => 'Abr',
    5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago',
    9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dic',
];
$agingLabels = [
    'por_vencer' => 'No vencida, incluye hoy',
    'atraso_1_30' => 'Vencida de 1 a 30 días',
    'atraso_31_60' => 'Vencida de 31 a 60 días',
    'atraso_61_90' => 'Vencida de 61 a 90 días',
    'atraso_91_180' => 'Vencida de 91 a 180 días',
    'atraso_mas_180' => 'Vencida más de 180 días',
    'sin_vencimiento' => 'Sin fecha de vencimiento',
];
$money = static fn(mixed $value): string => dineroCobranzas($value, $currency);
$percent = static fn(float $part, float $total): float => $total > 0 ? $part / $total * 100 : 0.0;
$periodLabel = $year === 'todos'
    ? ($monthValue === 'todos'
        ? 'Todos los años'
        : $monthLabels[(int) $monthValue] . ' de todos los años')
    : ($monthValue === 'todos'
        ? $year
        : $monthLabels[(int) $monthValue] . ' ' . $year);
$selectedClientLabel = $clientCode === '' ? 'Todos los clientes' : $clientCode;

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
$potentialHighDegrees = $pending > 0 ? (($analysis['potenciales']['alto']['deuda'] ?? 0.0) / $pending * 360) : 0.0;
$potentialMediumDegrees = $pending > 0 ? (($analysis['potenciales']['medio']['deuda'] ?? 0.0) / $pending * 360) : 0.0;
$overdueClients = $analysis['clientes_deuda'] ?? [];
usort($overdueClients, static function (array $a, array $b): int {
    return $b['vencido'] <=> $a['vencido']
        ?: $b['deuda'] <=> $a['deuda']
        ?: strcmp($a['cliente_nombre'], $b['cliente_nombre']);
});
$potentialClients = array_values(array_filter(
    $analysis['clientes_deuda'] ?? [],
    static fn(array $client): bool => $potentialLevel === 'todos'
        || ($client['potencial'] ?? '') === $potentialLevel
));
$potentialLabels = ['todos' => 'Todos los niveles', 'alto' => 'Nivel alto', 'medio' => 'Nivel medio', 'bajo' => 'Nivel bajo'];
$potentialQuery = [
    'carga' => $load['id'] ?? '',
    'anio' => $year,
    'mes' => $monthValue,
    'moneda' => $currency,
    'cliente' => $clientCode,
];

portalStart('Análisis de Cobranzas');
?>
<div class="clients-header">
    <?php portalBrand(); ?>
    <div>
        <h1>Análisis de Cobranzas</h1>
        <p>Seguimiento gerencial de la cartera importada.</p>
    </div>
</div>

<?php if ($isSystemAdmin): ?>
<section class="analysis-admin-alerts" aria-labelledby="analysis-admin-alerts-title">
    <div>
        <p class="eyebrow">Administración de sistemas</p>
        <h2 id="analysis-admin-alerts-title">Alertas semanales de Cobranzas</h2>
        <p>Destino: <strong><?= e($weeklyAlert['destinatarios'] ?? 'Sin configurar') ?></strong> · Programación prevista: lunes a las 8:00 (<?= e($weeklyAlert['time_zone'] ?? 'America/Lima') ?>).</p>
        <p>Esta semana: <?= (int) ($weeklyAlert['clientes'] ?? 0) ?> clientes, <?= (int) ($weeklyAlert['documentos'] ?? 0) ?> documentos.
            <?php if (!empty($weeklyAlert['enviado'])): ?>Enviado el <?= e($weeklyAlert['enviado_en']) ?>.<?php else: ?>Aún no enviado.<?php endif; ?>
        </p>
    </div>
    <div class="analysis-admin-alerts-actions">
        <a class="button button-secondary" href="cobranzas-alertas-instalador.php" download>Descargar instalador de programación</a>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="accion" value="enviar_alerta_cobranzas">
            <button type="submit"<?= !empty($weeklyAlert['enviado']) ? ' disabled' : '' ?>>Enviar alerta de esta semana</button>
        </form>
    </div>
    <p class="analysis-admin-alerts-help">El instalador se ejecuta una sola vez como administrador de Windows. El botón de envío evita duplicados: una sola alerta por semana.</p>
</section>
<?php if ($alertNotice !== ''): ?><p class="notice" role="status"><?= e($alertNotice) ?></p><?php endif; ?>
<?php if ($alertError !== ''): ?><p class="notice error" role="alert"><?= e($alertError) ?></p><?php endif; ?>
<?php endif; ?>

<section class="card analysis-filters" aria-label="Filtros del análisis">
    <form method="get" class="analysis-filter-form">
        <?php if ($load !== null): ?>
        <label>Carga
            <select name="carga">
                <?php foreach ($loads as $item): ?>
                <option value="<?= (int) $item['id'] ?>"<?= (int) $item['id'] === (int) $load['id'] ? ' selected' : '' ?>><?= e($item['creado_en'] . ' — ' . $item['archivo']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php endif; ?>
        <label>Año
            <select name="anio">
                <option value="todos"<?= $year === 'todos' ? ' selected' : '' ?>>Todos</option>
                <?php foreach ($years as $optionYear): ?><option value="<?= (int) $optionYear ?>"<?= $year === (string) $optionYear ? ' selected' : '' ?>><?= (int) $optionYear ?></option><?php endforeach; ?>
            </select>
        </label>
        <label>Mes
            <select name="mes">
                <option value="todos"<?= $monthValue === 'todos' ? ' selected' : '' ?>>Todos</option>
                <?php foreach ($monthLabels as $number => $label): ?><option value="<?= $number ?>"<?= $monthValue !== 'todos' && $number === (int) $monthValue ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
            </select>
        </label>
        <label>Moneda
            <select name="moneda">
                <option value="PEN"<?= $currency === 'PEN' ? ' selected' : '' ?>>Soles (PEN)</option>
                <option value="USD"<?= $currency === 'USD' ? ' selected' : '' ?>>Dólares (USD)</option>
            </select>
        </label>
        <label>Cliente
            <select name="cliente">
                <option value="">Todos los clientes</option>
                <?php if ($clientCode !== '' && !in_array($clientCode, array_column($clientOptions, 'cliente_codigo'), true)): ?>
                <option value="<?= e($clientCode) ?>" selected><?= e($clientCode) ?> (sin datos)</option>
                <?php endif; ?>
                <?php foreach ($clientOptions as $client): ?>
                <option value="<?= e($client['cliente_codigo']) ?>"<?= $clientCode === $client['cliente_codigo'] ? ' selected' : '' ?>><?= e($client['cliente_nombre'] . ' (' . $client['cliente_codigo'] . ')') ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="submit">Actualizar</button>
    </form>
</section>

<?php if ($load === null): ?>
<p class="collections-notice">Todavía no hay datos de cobranzas. Sube una cartera en <a href="cobros-recurrentes.php">Clientes por Cobrar</a>.</p>
<?php else: ?>
<div class="analysis-context">
    <strong><?= e($periodLabel) ?> · <?= $currency ?> · <?= e($selectedClientLabel) ?></strong>
    <span>Reporte: <?= e($load['desde']) ?> → <?= e($load['hasta']) ?> · Carga: <?= e($load['creado_en']) ?></span>
    <span>El pendiente proviene de la carga seleccionada; lo cobrado usa la fecha de ingreso en banco, igual que el reporte de pagos.</span>
</div>

<section class="analysis-kpis" aria-label="Indicadores principales">
    <article class="analysis-kpi analysis-kpi-blue"><span aria-hidden="true"><?= $currency === 'PEN' ? 'S/' : 'US$' ?></span><div><h2>Total analizado</h2><strong><?= e($money($analysis['cartera'])) ?></strong><small>Cobrado del período + pendiente; no incluye saldos a favor</small></div></article>
    <article class="analysis-kpi analysis-kpi-green"><span aria-hidden="true">✓</span><div><h2>Cobrado</h2><strong><?= e($money($analysis['cobrado'])) ?></strong><small>Fecha de ingreso en banco · <?= (int) $analysis['documentos_cobrados'] ?> partidas</small></div></article>
    <article class="analysis-kpi analysis-kpi-orange"><span aria-hidden="true">↗</span><div><h2>Saldo pendiente</h2><strong><?= e($money($analysis['pendiente'])) ?></strong><small><?= (int) $analysis['documentos'] ?> documentos</small></div></article>
    <article class="analysis-kpi analysis-kpi-red"><span aria-hidden="true">!</span><div><h2>Saldo vencido</h2><strong><?= e($money($analysis['vencido'])) ?></strong><small><?= number_format($percent($overdue, $pending), 1) ?>% del pendiente</small></div></article>
    <article class="analysis-kpi analysis-kpi-teal"><span aria-hidden="true">♟</span><div><h2>Clientes en carga</h2><strong><?= $loadClientCount ?></strong><small><?= (int) $analysis['clientes'] ?> con deuda positiva en <?= $currency ?></small></div></article>
    <article class="analysis-kpi analysis-kpi-purple"><span aria-hidden="true">▦</span><div><h2>Documentos</h2><strong><?= (int) $analysis['documentos'] ?></strong><small><?= (int) $analysis['documentos_cobrados'] ?> marcados como pagados</small></div></article>
    <article class="analysis-kpi analysis-kpi-gold"><span aria-hidden="true">◷</span><div><h2>Días de mora</h2><strong><?= number_format($analysis['dias_promedio'], 1) ?></strong><small>Promedio ponderado</small></div></article>
</section>

<div class="analysis-grid">
    <section class="analysis-panel analysis-aging" aria-labelledby="analysis-aging-title">
        <div class="analysis-panel-heading">
            <h2 id="analysis-aging-title">Antigüedad de la cartera</h2>
            <span><?= e($money($pending)) ?></span>
        </div>
        <p>Distribución del saldo pendiente según su vencimiento.</p>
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
            <h2 id="analysis-clients-title">Clientes con mayor mora</h2>
            <a href="cobranzas.php?<?= e(http_build_query(['carga' => $load['id'], 'anio' => $year, 'moneda' => $currency, 'cliente' => $clientCode])) ?>">Ver cartera</a>
        </div>
        <div class="table-wrap">
            <table class="analysis-clients-table">
                <thead><tr><th>#</th><th>Cliente</th><th>Saldo</th><th>Vencido</th><th>Días vencidos</th><th>Año de deuda</th><th>Mora</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($overdueClients, 0, 5) as $index => $client): ?>
                <tr>
                    <td><?= $index + 1 ?></td>
                    <td><strong><?= e($client['cliente_nombre']) ?></strong><small><?= e($client['cliente_codigo']) ?></small></td>
                    <td><?= e($money($client['deuda'])) ?></td>
                    <td class="analysis-overdue-amount"><?= e($money($client['vencido'])) ?></td>
                    <td><?= (int) $client['dias_vencidos_maximos'] ?> día<?= (int) $client['dias_vencidos_maximos'] === 1 ? '' : 's' ?></td>
                    <td><?= $client['anio_deuda'] === null ? '—' : (int) $client['anio_deuda'] ?></td>
                    <td><span class="analysis-badge analysis-badge-<?= $percent((float) $client['vencido'], (float) $client['deuda']) >= 50 ? 'danger' : 'normal' ?>"><?= number_format($percent((float) $client['vencido'], (float) $client['deuda']), 1) ?>%</span></td>
                </tr>
                <?php endforeach; ?>
                <?php if (!$overdueClients): ?><tr><td colspan="7">No hay deuda pendiente.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="analysis-panel analysis-potential" aria-labelledby="analysis-potential-title">
        <div class="analysis-panel-heading">
            <h2 id="analysis-potential-title">Clientes potenciales por aporte</h2>
            <span><?= (int) $analysis['clientes'] ?> clientes con saldo pendiente</span>
        </div>
        <p>Priorización por concentración de deuda: los clientes se agrupan hasta completar el 50%, 80% y 100% del saldo pendiente.</p>
        <ol class="analysis-potential-pyramid">
            <?php foreach (['alto', 'medio', 'bajo'] as $level):
                $potential = $analysis['potenciales'][$level];
            ?>
            <li class="analysis-potential-<?= $level ?><?= $potentialLevel === $level ? ' is-selected' : '' ?>">
                <a href="?<?= e(http_build_query($potentialQuery + ['nivel_potencial' => $level])) ?>#clientes-potenciales" aria-current="<?= $potentialLevel === $level ? 'true' : 'false' ?>">
                <strong><?= strtoupper($level) ?></strong>
                <span><?= (int) $potential['clientes'] ?> cliente<?= (int) $potential['clientes'] === 1 ? '' : 's' ?> · <?= number_format($percent((float) $potential['deuda'], $pending), 1) ?>%</span>
                <small><?= e($money($potential['deuda'])) ?></small>
                </a>
            </li>
            <?php endforeach; ?>
        </ol>
    </section>

    <section class="analysis-panel" aria-labelledby="analysis-potential-share-title">
        <div class="analysis-panel-heading">
            <h2 id="analysis-potential-share-title">Participación por nivel</h2>
        </div>
        <div class="analysis-donut-layout">
            <div class="analysis-potential-donut<?= $pending <= 0 ? ' analysis-donut-empty' : '' ?>"
                style="--potential-high: <?= number_format($potentialHighDegrees, 3, '.', '') ?>deg; --potential-medium: <?= number_format($potentialMediumDegrees, 3, '.', '') ?>deg"
                role="img" aria-label="Participación de la deuda por nivel de prioridad">
                <span><strong><?= e($money($pending)) ?></strong><small>Saldo potencial</small></span>
            </div>
            <dl class="analysis-legend">
                <?php foreach (['alto' => 'Alto', 'medio' => 'Medio', 'bajo' => 'Bajo'] as $level => $label): ?>
                <div><dt><i class="analysis-potential-dot-<?= $level ?>"></i><?= $label ?></dt><dd><?= number_format($percent((float) $analysis['potenciales'][$level]['deuda'], $pending), 1) ?>%</dd></div>
                <?php endforeach; ?>
            </dl>
        </div>
    </section>

    <section id="clientes-potenciales" class="analysis-panel analysis-potential-clients" aria-labelledby="analysis-potential-clients-title">
        <div class="analysis-panel-heading">
            <h2 id="analysis-potential-clients-title">Clientes potenciales: <?= e($potentialLabels[$potentialLevel]) ?> (<?= count($potentialClients) ?>)</h2>
            <a href="cobranzas.php?<?= e(http_build_query(['carga' => $load['id'], 'anio' => $year, 'moneda' => $currency])) ?>">Ver cartera completa</a>
        </div>
        <p class="analysis-potential-filter">Mostrando <?= count($potentialClients) ?> de <?= (int) $analysis['clientes'] ?> clientes con saldo pendiente.</p>
        <?php if ($potentialLevel !== 'todos'): ?>
        <p class="analysis-potential-filter"><strong>Nivel seleccionado:</strong> <?= e($potentialLabels[$potentialLevel]) ?></p>
        <p class="analysis-potential-filter"><a href="?<?= e(http_build_query($potentialQuery)) ?>#clientes-potenciales">Ver todos los niveles</a> · <?= count($potentialClients) ?> cliente<?= count($potentialClients) === 1 ? '' : 's' ?> exactos</p>
        <?php endif; ?>
        <div class="table-wrap">
            <table class="analysis-clients-table">
                <thead><tr><th>#</th><th>Cliente</th><th>Saldo pendiente</th><th>Aporte</th><th>Nivel</th></tr></thead>
                <tbody>
                <?php foreach ($potentialClients as $index => $client): ?>
                <tr>
                    <td><?= $index + 1 ?></td>
                    <td><a href="cobros-recurrentes.php?<?= e(http_build_query(['carga' => $load['id'], 'moneda' => $currency, 'buscar' => $client['cliente_codigo']])) ?>"><strong><?= e($client['cliente_nombre']) ?></strong></a><small><?= e($client['cliente_codigo']) ?></small></td>
                    <td><?= e($money($client['deuda'])) ?></td>
                    <td><?= number_format($percent((float) $client['deuda'], $pending), 1) ?>%</td>
                    <td><span class="analysis-potential-badge analysis-potential-badge-<?= e($client['potencial']) ?>"><?= e(ucfirst($client['potencial'])) ?></span></td>
                </tr>
                <?php endforeach; ?>
                <?php if (!$potentialClients): ?><tr><td colspan="5">No hay clientes potenciales en este nivel.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="analysis-panel" aria-labelledby="analysis-income-title">
        <div class="analysis-panel-heading"><h2 id="analysis-income-title">Cobranza del período</h2></div>
        <div class="analysis-donut-layout">
            <div class="analysis-collection-donut<?= $analysis['cartera'] <= 0 ? ' analysis-donut-empty' : '' ?>" style="--collected: <?= number_format($collectionDegrees, 3, '.', '') ?>deg" role="img" aria-label="Cobrado <?= e($money($analysis['cobrado'])) ?>; pendiente <?= e($money($pending)) ?>">
                <span><strong><?= number_format($analysis['tasa_cobranza'], 1) ?>%</strong><small>Cobrado</small></span>
            </div>
            <dl class="analysis-legend">
                <div><dt><i class="analysis-dot-green"></i>Cobrado</dt><dd><?= e($money($analysis['cobrado'])) ?></dd></div>
                <div><dt><i class="analysis-dot-blue"></i>Pendiente</dt><dd><?= e($money($pending)) ?></dd></div>
                <div><dt><i class="analysis-dot-gray"></i>Saldo a favor</dt><dd><?= e($money($analysis['saldo_favor'])) ?></dd></div>
            </dl>
        </div>
    </section>

    <section class="analysis-panel" aria-labelledby="analysis-aging-shape-title">
        <div class="analysis-panel-heading"><h2 id="analysis-aging-shape-title">Composición del pendiente</h2></div>
        <div class="analysis-composition">
            <div class="analysis-composition-donut<?= $pending <= 0 ? ' analysis-donut-empty' : '' ?>" style="--overdue: <?= number_format($overdueDegrees, 3, '.', '') ?>deg; --current: <?= number_format($currentDegrees, 3, '.', '') ?>deg" role="img">
                <span><strong><?= e($money($pending)) ?></strong><small>Total pendiente</small></span>
            </div>
            <ul class="analysis-composition-list">
                <li><i class="analysis-dot-red"></i><span>Vencido</span><strong><?= number_format($percent($overdue, $pending), 1) ?>%</strong></li>
                <li><i class="analysis-dot-blue"></i><span>No vencido</span><strong><?= number_format($percent($currentDebt, $pending), 1) ?>%</strong></li>
                <li><i class="analysis-dot-gold"></i><span>Sin fecha</span><strong><?= number_format($percent($noDueDate, $pending), 1) ?>%</strong></li>
            </ul>
        </div>
    </section>

    <section class="analysis-panel analysis-trend" aria-labelledby="analysis-trend-title">
        <div class="analysis-panel-heading">
            <h2 id="analysis-trend-title">Evolución de la cartera</h2>
            <span>Cobrado según ingreso en banco; pendiente según vencimiento</span>
        </div>
        <div class="analysis-chart-legend"><span><i class="analysis-dot-green"></i>Cobrado</span><span><i class="analysis-dot-blue"></i>Pendiente</span></div>
        <div class="analysis-trend-bars" role="img" aria-label="Cobrado y pendiente por mes">
            <?php foreach ($trendMonths as $trendMonth):
                $monthNumber = (int) substr($trendMonth['key'], 5, 2);
                $trendTotal = (float) $trendMonth['cobrado'] + (float) $trendMonth['pendiente'];
            ?>
            <div class="analysis-trend-month" title="<?= e($trendMonth['key'] . ': ' . $money($trendMonth['cobrado']) . ' cobrado, ' . $money($trendMonth['pendiente']) . ' pendiente') ?>">
                <div><i class="analysis-trend-collected" style="height: <?= number_format((float) $trendMonth['cobrado'] / $maxTrend * 100, 2, '.', '') ?>%"></i><i class="analysis-trend-pending" style="height: <?= number_format((float) $trendMonth['pendiente'] / $maxTrend * 100, 2, '.', '') ?>%"></i></div>
                <small><?= e($monthLabels[$monthNumber] ?? $trendMonth['key']) ?></small>
                <span class="sr-only"><?= e($money($trendTotal)) ?></span>
            </div>
            <?php endforeach; ?>
            <?php if (!$trendMonths): ?><p class="analysis-empty">Sin datos para mostrar.</p><?php endif; ?>
        </div>
    </section>

    <aside class="analysis-panel analysis-alerts" aria-labelledby="analysis-alerts-title">
        <div class="analysis-panel-heading"><h2 id="analysis-alerts-title">Indicadores clave</h2></div>
        <ul>
            <li class="<?= $percent($overdue, $pending) >= 40 ? 'analysis-alert-danger' : 'analysis-alert-success' ?>">
                <span aria-hidden="true"><?= $percent($overdue, $pending) >= 40 ? '!' : '✓' ?></span>
                <div><strong>Tasa de mora: <?= number_format($percent($overdue, $pending), 1) ?>%</strong><small><?= e($money($overdue)) ?> del saldo pendiente está vencido.</small></div>
            </li>
            <li class="<?= $analysis['dias_promedio'] > 30 ? 'analysis-alert-danger' : 'analysis-alert-warning' ?>">
                <span aria-hidden="true">◷</span>
                <div><strong><?= number_format($analysis['dias_promedio'], 1) ?> días promedio</strong><small>La antigüedad máxima es de <?= (int) $analysis['dias_maximos'] ?> días.</small></div>
            </li>
            <li class="<?= $analysis['concentracion'] > 30 ? 'analysis-alert-warning' : 'analysis-alert-success' ?>">
                <span aria-hidden="true">♟</span>
                <div><strong>Concentración: <?= number_format($analysis['concentracion'], 1) ?>%</strong><small>Porcentaje del pendiente concentrado en el cliente principal.</small></div>
            </li>
            <li class="analysis-alert-neutral">
                <span aria-hidden="true">i</span>
                <div><strong><?= e($money($analysis['sin_vencimiento'])) ?> sin fecha</strong><small>Revise estos documentos para completar su vencimiento.</small></div>
            </li>
        </ul>
    </aside>
</div>
<?php endif; ?>
<?php portalEnd(); ?>
