<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/cobranzas-datos.php';
exigirPermiso('Cobranzas', 'ver');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigirPermiso('Cobranzas', 'crear');
    if (!$_POST && !$_FILES && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        http_response_code(413);
        exit('La carga supera el límite configurado en el servidor.');
    }
    if (!validCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('La sesión del formulario ha vencido.');
    }
    if (($_POST['accion'] ?? null) === 'cambiar_estado_pago') {
        $importId = $_POST['importacion_id'] ?? null;
        $clientCode = $_POST['cliente_codigo'] ?? null;
        $document = $_POST['documento'] ?? null;
        $paymentState = $_POST['estado_pago'] ?? null;
        if (!is_string($importId) || !ctype_digit($importId) || (int) $importId < 1
            || !is_string($clientCode) || $clientCode === '' || mb_strlen($clientCode) > 100
            || !is_string($document) || $document === '' || mb_strlen($document) > 150
            || !is_string($paymentState) || !in_array($paymentState, ['Pendiente', 'Pagado'], true)
        ) {
            http_response_code(400);
            exit('Los datos del estado de pago no son válidos.');
        }
        try {
            cambiarEstadoPagoCobranzas($db, (int) $importId, $clientCode, $document, $paymentState, (int) $_SESSION['id_usuario']);
            $queryString = http_build_query($_GET);
            header('Location: cobros-recurrentes.php' . ($queryString !== '' ? '?' . $queryString : '') . '#pago-guardado', true, 303);
            exit;
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        } catch (PDOException $exception) {
            error_log('Smart Business actualización de pago de cobranzas: ' . $exception->getMessage());
            $error = 'No se pudo actualizar el estado de pago. Contacta al administrador.';
        }
    } elseif (($_POST['accion'] ?? null) === 'cambiar_fecha_ingreso') {
        $importId = $_POST['importacion_id'] ?? null;
        $clientCode = $_POST['cliente_codigo'] ?? null;
        $document = $_POST['documento'] ?? null;
        $date = $_POST['fecha_ingreso'] ?? null;
        if (!is_string($importId) || !ctype_digit($importId)
            || !is_string($clientCode) || !is_string($document) || !is_string($date)
        ) {
            http_response_code(400);
            exit('Los datos de la fecha de ingreso no son válidos.');
        }
        try {
            cambiarFechaIngresoCobranzas($db, (int) $importId, $clientCode, $document, $date);
            $queryString = http_build_query($_GET);
            header('Location: cobros-recurrentes.php' . ($queryString !== '' ? '?' . $queryString : '') . '#detalle-documentos', true, 303);
            exit;
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        } catch (PDOException $exception) {
            error_log('Smart Business fecha de ingreso de cobranzas: ' . $exception->getMessage());
            $error = 'No se pudo guardar la fecha de ingreso. Contacta al administrador.';
        }
    } else {
        try {
            require __DIR__ . '/cobranzas-importar.php';
            if (!extension_loaded('gd') || !extension_loaded('zip')) {
                throw new RuntimeException('El servidor necesita las extensiones PHP gd y zip para importar Excel.');
            }
            $_SESSION['cobranzas_revision'] = prepararCobranzas($db, $_FILES['archivo'] ?? []);
            header('Location: cobranzas-revision.php', true, 303);
            exit;
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        } catch (PDOException | RuntimeException | \PhpOffice\PhpSpreadsheet\Exception $exception) {
            error_log('Smart Business importación de cobranzas: ' . $exception->getMessage());
            $error = 'No se pudo importar el archivo. Verifica la instalación y contacta al administrador.';
        }
    }
}

try {
    $loads = cargasCobranzas($db);
    $load = cargaCobranzas($loads, $_GET['carga'] ?? null);
} catch (InvalidArgumentException $exception) {
    http_response_code(400);
    exit(e($exception->getMessage()));
} catch (PDOException $exception) {
    error_log('Smart Business consulta de cobranzas: ' . $exception->getMessage());
    http_response_code(503);
    exit('No se pudo consultar cobranzas. Verifica que el esquema esté instalado.');
}

$currency = $_GET['moneda'] ?? 'PEN';
$search = $_GET['buscar'] ?? '';
$state = $_GET['estado'] ?? 'todos';
$year = $_GET['anio'] ?? 'todos';
$pageValue = $_GET['pagina'] ?? '1';
$detail = $_GET['detalle'] ?? '';
$detailCurrency = $_GET['detalle_moneda'] ?? '';
$detailLabels = etiquetasResumenCobranzas();
if (!is_string($currency) || !in_array($currency, ['PEN', 'USD', 'TODOS'], true)
    || !is_string($search) || mb_strlen($search) > 100
    || !is_string($state) || !in_array($state, ['todos', 'vencido', 'por_vencer', 'sin_vencimiento', 'favor'], true)
    || !is_string($year) || ($year !== 'todos' && (preg_match('/\A[0-9]{4}\z/', $year) !== 1 || (int) $year < 1000))
    || !is_string($pageValue) || !ctype_digit($pageValue) || (int) $pageValue < 1 || (int) $pageValue > 10000
    || !is_string($detail) || ($detail !== '' && !isset($detailLabels[$detail]))
    || !is_string($detailCurrency) || ($detail === '' && $detailCurrency !== '')
    || ($detail !== '' && (!in_array($detailCurrency, ['PEN', 'USD'], true)
        || ($currency !== 'TODOS' && $currency !== $detailCurrency)))
) {
    http_response_code(400);
    exit('Selecciona filtros válidos.');
}
$returnQuery = null;
$returnUrl = '';
$returnState = $_GET['volver'] ?? null;
if (is_array($returnState)) {
    $returnYear = $returnState['anio'] ?? null;
    $returnMonth = $returnState['mes'] ?? null;
    $returnCurrency = $returnState['moneda'] ?? null;
    $returnClient = $returnState['cliente'] ?? null;
    $returnLoad = $returnState['carga'] ?? null;
    $returnPagePen = $returnState['pagina_clientes_pen'] ?? null;
    $returnPageUsd = $returnState['pagina_clientes_usd'] ?? null;
    $returnSection = $returnState['seccion'] ?? null;
    $returnPage = $returnState['pagina_clientes'] ?? '1';
    $returnClientSearch = $returnState['buscar_clientes'] ?? '';
    $lastDashboardYear = (int) date('Y') + 1;
    $validReturnState = is_string($returnYear)
        && ($returnYear === 'todos' || (preg_match('/\A[0-9]{4}\z/', $returnYear) === 1
            && (int) $returnYear >= 2018 && (int) $returnYear <= $lastDashboardYear))
        && is_string($returnMonth)
        && ($returnMonth === 'todos' || (ctype_digit($returnMonth) && (int) $returnMonth >= 1 && (int) $returnMonth <= 12))
        && is_string($returnCurrency) && in_array($returnCurrency, ['PEN', 'USD', 'TODOS'], true)
        && is_string($returnClient) && mb_strlen($returnClient) <= 100
        && is_string($returnLoad) && ctype_digit($returnLoad) && (int) $returnLoad > 0
        && is_string($returnPagePen) && ctype_digit($returnPagePen) && (int) $returnPagePen >= 1 && (int) $returnPagePen <= 10000
        && is_string($returnPageUsd) && ctype_digit($returnPageUsd) && (int) $returnPageUsd >= 1 && (int) $returnPageUsd <= 10000
        && is_string($returnPage) && ctype_digit($returnPage) && (int) $returnPage >= 1 && (int) $returnPage <= 10000
        && is_string($returnClientSearch) && mb_strlen($returnClientSearch) <= 100
        && is_string($returnSection) && in_array($returnSection, ['pen', 'usd', 'todos'], true);
    if ($validReturnState) {
        $returnQuery = [
            'anio' => $returnYear,
            'mes' => $returnMonth,
            'moneda' => $returnCurrency,
            'cliente' => $returnClient,
            'carga' => (int) $returnLoad,
            'pagina_clientes_pen' => (int) $returnPagePen,
            'pagina_clientes_usd' => (int) $returnPageUsd,
            'pagina_clientes' => (int) $returnPage,
            'buscar_clientes' => $returnClientSearch,
            'seccion' => $returnSection,
        ];
        $returnUrl = 'cobranzas.php?' . http_build_query(array_diff_key($returnQuery, ['seccion' => true]))
            . '#clientes-con-deuda-' . $returnSection;
    }
}
$pageNumber = (int) $pageValue;
$imported = $load !== null && ($_SESSION['cobranzas_importada'] ?? null) === (int) $load['id'];
unset($_SESSION['cobranzas_importada']);
$rows = [];
$count = 0;
$summaries = [];
$currencies = [];
$years = [];
$clientOptions = [];
if ($load !== null) {
    $allCurrencies = $currency === 'TODOS';
    $currencies = $allCurrencies ? ['PEN', 'USD'] : [$currency];
    $balance = $currency === 'USD' ? 'saldo_usd' : 'saldo_pen';
    $charge = $currency === 'USD' ? 'cargo_usd' : 'cargo_pen';
    $credit = $currency === 'USD' ? 'abono_usd' : 'abono_pen';
    $start = $year === 'todos' ? null : $year . '-01-01';
    $end = $year === 'todos' || $year === '9999' ? null : sprintf('%04d-01-01', (int) $year + 1);
    try {
        $clientOptions = clientesCobranzas($db, (int) $load['id']);
        foreach ($currencies as $summaryCurrency) {
            $years = array_merge($years, aniosCobranzas($db, (int) $load['id'], $summaryCurrency));
            $summaries[$summaryCurrency] = resumenCobranzas($db, (int) $load['id'], $summaryCurrency, $start, $end, $search, $state);
        }
        $years = array_values(array_unique($years));
        rsort($years, SORT_NUMERIC);
        if ($year !== 'todos' && !in_array((int) $year, $years, true)) {
            $years[] = (int) $year;
            rsort($years, SORT_NUMERIC);
        }
        if ($detail !== '') {
            [$where, $params] = filtrosDetalleCobranzas((int) $load['id'], $detailCurrency, $start, $end, $search, $state, $detail);
        } elseif ($allCurrencies) {
            [$where, $params] = filtrosDocumentosTodasMonedasCobranzas((int) $load['id'], $start, $end, $search, $state);
        } else {
            [$where, $params] = filtrosDocumentosCobranzas((int) $load['id'], $currency, $start, $end, $search, $state);
        }
        $statement = $db->prepare("SELECT COUNT(*) FROM cobranzas_documentos WHERE $where");
        $statement->execute($params);
        $count = (int) $statement->fetchColumn();
        $offset = ($pageNumber - 1) * 50;
        $statement = $db->prepare("SELECT d.*, DATEDIFF(CURDATE(), d.vencimiento_documento) AS dias_vencidos,
            COALESCE(ep.estado_pago, 'Pendiente') AS estado_pago,
            DATE_FORMAT(ep.pagado_en, '%d/%m/%Y %H:%i') AS pagado_en_formato, ep.fecha_ingreso
            FROM (
                SELECT * FROM cobranzas_documentos WHERE $where
                ORDER BY vencimiento_documento IS NULL, vencimiento_documento, id LIMIT 50 OFFSET $offset
            ) d
            LEFT JOIN cobranzas_estados_pago ep
                ON ep.cliente_codigo = d.cliente_codigo AND ep.documento = d.documento
            ORDER BY d.vencimiento_documento IS NULL, d.vencimiento_documento, d.id");
        $statement->execute($params);
        $rows = $statement->fetchAll();
    } catch (PDOException $exception) {
        error_log('Smart Business listado de cobranzas: ' . $exception->getMessage());
        http_response_code(503);
        exit('No fue posible consultar los documentos de cobranza.');
    }
}

$statusForBalance = static function (array $item, string $balanceColumn): string {
    $amount = (float) $item[$balanceColumn];
    return $amount < 0 ? 'Saldo a favor' : ($amount == 0 ? 'Sin saldo' : ($item['vencimiento_documento'] === null ? 'Sin vencimiento' : ((int) $item['dias_vencidos'] > 0 ? 'Vencido ' . (int) $item['dias_vencidos'] . ' días' : ((int) $item['dias_vencidos'] === 0 ? 'Vence hoy' : 'Por vencer'))));
};
$statusForDocument = static function (array $item) use ($currency, $statusForBalance): string {
    if ($currency !== 'TODOS') {
        return $statusForBalance($item, $currency === 'USD' ? 'saldo_usd' : 'saldo_pen');
    }
    if ((float) $item['saldo_pen'] > 0) {
        return $statusForBalance($item, 'saldo_pen');
    }
    if ((float) $item['saldo_usd'] > 0) {
        return $statusForBalance($item, 'saldo_usd');
    }
    return (float) $item['saldo_pen'] < 0 || (float) $item['saldo_usd'] < 0 ? 'Saldo a favor' : 'Sin saldo';
};
$canChangePayment = puede('Cobranzas', 'crear');

portalStart('Clientes por Cobrar');
?>
<div class="clients-header">
    <?php portalBrand(); ?>
    <div><h1>Clientes por Cobrar</h1><p>Cartera de cuentas por cobrar importada desde Excel.</p></div>
    <?php if ($returnUrl !== ''): ?><a class="button button-secondary" href="<?= e($returnUrl) ?>">Volver a Cobranzas</a><?php endif; ?>
</div>
<?php if ($error !== ''): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($imported): ?><p class="notice" role="status">Carga importada correctamente: <?= (int) $load['registros'] ?> documentos.</p><?php endif; ?>
<?php if ($canChangePayment): ?>
<section class="card recurring-filters">
    <h2>Subir cartera</h2>
    <p>Selecciona un reporte completo SIFI de cuentas por cobrar (.xls, máximo 10 MB). Podrás revisar las diferencias antes de aplicarlo; la carga anterior se conserva.</p>
    <form method="post" enctype="multipart/form-data" class="recurring-upload">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <label>Archivo Excel <input type="file" name="archivo" accept=".xls,application/vnd.ms-excel" required></label>
        <button type="submit">Subir Excel</button>
    </form>
</section>
<?php endif; ?>
<?php if ($load === null): ?>
    <p class="collections-notice">Aún no hay una cartera importada.</p>
<?php else: ?>
<p class="collections-notice">Reporte del <?= e($load['desde']) ?> al <?= e($load['hasta']) ?>; cargado el <?= e($load['creado_en']) ?>. Los vencimientos se calculan con la columna D a la fecha actual sobre los saldos de esta carga; la cartera puede haber cambiado desde la exportación.</p>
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
<form method="get" class="card recurring-filters recurring-search">
    <?php if ($returnQuery !== null): foreach ($returnQuery as $key => $value): ?><input type="hidden" name="volver[<?= e($key) ?>]" value="<?= e((string) $value) ?>"><?php endforeach; endif; ?>
    <label>Carga
        <select name="carga"><?php foreach ($loads as $item): ?><option value="<?= (int) $item['id'] ?>"<?= (int) $item['id'] === (int) $load['id'] ? ' selected' : '' ?>><?= e($item['creado_en'] . ' — ' . $item['archivo']) ?></option><?php endforeach; ?></select>
    </label>
    <label>Moneda <select name="moneda"><option value="PEN"<?= $currency === 'PEN' ? ' selected' : '' ?>>Soles</option><option value="USD"<?= $currency === 'USD' ? ' selected' : '' ?>>Dólares</option><option value="TODOS"<?= $currency === 'TODOS' ? ' selected' : '' ?>>Todos</option></select></label>
    <label>Año <select name="anio"><option value="todos">Todos</option><?php foreach ($years as $optionYear): ?><option value="<?= $optionYear ?>"<?= $year === (string) $optionYear ? ' selected' : '' ?>><?= $optionYear ?></option><?php endforeach; ?></select></label>
    <label>Buscar cliente, RUC/código, documento u orden <input type="search" name="buscar" value="<?= e($search) ?>" maxlength="100" list="cobranzas-clientes"></label>
    <datalist id="cobranzas-clientes">
        <?php foreach ($clientOptions as $client): ?><option value="<?= e($client['cliente_codigo']) ?>" label="<?= e($client['cliente_nombre']) ?>"></option><?php endforeach; ?>
    </datalist>
    <label>Estado <select name="estado"><option value="todos">Todos</option><option value="vencido"<?= $state === 'vencido' ? ' selected' : '' ?>>Vencidos</option><option value="por_vencer"<?= $state === 'por_vencer' ? ' selected' : '' ?>>Por vencer</option><option value="sin_vencimiento"<?= $state === 'sin_vencimiento' ? ' selected' : '' ?>>Sin vencimiento</option><option value="favor"<?= $state === 'favor' ? ' selected' : '' ?>>Saldos a favor</option></select></label>
    <button type="submit">Consultar</button>
</form>
<p class="collections-notice">Año: deudas por vencimiento de la columna D o por emisión si falta; saldos a favor y documentos sin saldo por emisión.</p>
<p class="collections-notice">Resumen de los documentos que coinciden con la carga, moneda, año, búsqueda y estado seleccionados; incluye todas las páginas.<?php if ($allCurrencies): ?> Los importes en soles y dólares se resumen por separado.<?php endif; ?></p>
<p class="collections-notice"><strong>Cómo leer el resumen:</strong> el saldo positivo suma solo los saldos mayores que cero de documentos no marcados como pagados, sin descontar saldos a favor. Los cargos originales restan el saldo positivo de los documentos marcados como pagados y no descuentan los abonos del reporte; los abonos totales se mantienen como aparecen en el Excel. Las tarjetas de vencimiento excluyen los documentos marcados como pagados.</p>
<?php
$baseQuery = ['carga' => $load['id'], 'moneda' => $currency, 'anio' => $year, 'buscar' => $search, 'estado' => $state];
if ($returnQuery !== null) {
    $baseQuery['volver'] = $returnQuery;
}
?>
<p class="collections-notice">Selecciona una tarjeta para ver los documentos que componen su importe.</p>
<section class="collections-currency-summaries" aria-label="Resumen de la cartera por moneda">
    <?php foreach ($currencies as $summaryCurrency):
        $summary = $summaries[$summaryCurrency];
    ?>
    <div class="collections-currency-summary">
        <?php if ($allCurrencies): ?><h3><?= $summaryCurrency === 'PEN' ? 'Soles' : 'Dólares' ?></h3><?php endif; ?>
        <div class="collections-stats">
            <?php foreach ($detailLabels as $key => $label): ?>
                <a class="collections-stat collections-stat-link<?= in_array($key, ['cargos', 'saldo_neto'], true) ? ' collections-stat-payment-highlight' : '' ?><?= $detail === $key && $detailCurrency === $summaryCurrency ? ' is-selected' : '' ?>" href="?<?= e(http_build_query($baseQuery + ['detalle' => $key, 'detalle_moneda' => $summaryCurrency])) ?>#detalle-documentos"<?= $detail === $key && $detailCurrency === $summaryCurrency ? ' aria-current="true"' : '' ?>><div><strong><?= e(dineroCobranzas($summary[$key], $summaryCurrency)) ?></strong><span><?= e($label) ?></span></div></a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>
</section>
<section id="detalle-documentos" class="card recurring-list">
    <span id="pago-guardado"></span>
    <h2>Documentos (<?= $count ?>)</h2>
    <?php if ($detail !== ''): ?>
    <p>Detalle: <?= e($detailLabels[$detail]) ?> · <?= $detailCurrency === 'PEN' ? 'Soles' : 'Dólares' ?>. <a href="?<?= e(http_build_query($baseQuery)) ?>#detalle-documentos">Ver todos los documentos</a></p>
    <?php endif; ?>
    <p class="recurring-scroll-hint">Desliza horizontalmente para ver todas las columnas; desplázate dentro de la tabla para recorrer los documentos.</p>
    <div class="table-wrap" role="region" aria-label="Listado de documentos" tabindex="0">
        <table class="recurring-table<?= $allCurrencies ? ' recurring-table-all-currencies' : '' ?>">
            <thead><tr><th>Cliente</th><th>RUC / código</th><th>Documento / orden</th><th>Emisión</th><th>Vencimiento (columna D)</th><th>Estado</th><th>Pago</th><th>Fecha de Ingreso en Banco</th><?php if ($allCurrencies): ?><th>Cargo (S/)</th><th>Abono (S/)</th><th>Saldo (S/)</th><th>Cargo (US$)</th><th>Abono (US$)</th><th>Saldo (US$)</th><?php else: ?><th><?= $currency === 'PEN' ? 'Cargo (Q)' : 'Cargo' ?></th><th><?= $currency === 'PEN' ? 'Abono (R)' : 'Abono' ?></th><th><?= $currency === 'PEN' ? 'Saldo (S)' : 'Saldo' ?></th><?php endif; ?><th>Referencia</th></tr></thead>
            <tbody><?php foreach ($rows as $item):
                $status = $statusForDocument($item);
            ?><tr>
                <td><?= e($item['cliente_nombre']) ?></td>
                <td><?= e($item['cliente_codigo']) ?></td>
                <td><?= e($item['documento']) ?><br><small><?= e($item['orden']) ?></small></td>
                <td><?= e($item['emision']) ?></td><td><?= $item['vencimiento_documento'] === null ? '—' : e($item['vencimiento_documento']) ?></td>
                <td><?= e($status) ?></td>
                <td class="recurring-payment-cell">
                    <?php if ($canChangePayment): ?>
                    <form method="post" class="recurring-payment-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="accion" value="cambiar_estado_pago">
                        <input type="hidden" name="importacion_id" value="<?= (int) $load['id'] ?>">
                        <input type="hidden" name="cliente_codigo" value="<?= e($item['cliente_codigo']) ?>">
                        <input type="hidden" name="documento" value="<?= e($item['documento']) ?>">
                        <select name="estado_pago" class="recurring-payment-select recurring-payment-<?= $item['estado_pago'] === 'Pagado' ? 'paid' : 'pending' ?>" aria-label="Estado de pago del documento <?= e($item['documento']) ?>">
                            <option value="Pendiente"<?= $item['estado_pago'] === 'Pendiente' ? ' selected' : '' ?>>Pendiente</option>
                            <option value="Pagado"<?= $item['estado_pago'] === 'Pagado' ? ' selected' : '' ?>>Pagado</option>
                        </select>
                        <noscript><button type="submit">Guardar</button></noscript>
                    </form>
                    <?php else: ?>
                    <strong><?= e($item['estado_pago']) ?></strong>
                    <?php endif; ?>
                    <?php if ($item['estado_pago'] === 'Pagado' && $item['pagado_en_formato'] !== null): ?><small><?= e($item['pagado_en_formato']) ?></small><?php endif; ?>
                </td>
                <td>
                    <?php if ($canChangePayment): ?>
                    <form method="post" class="recurring-bank-date-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="accion" value="cambiar_fecha_ingreso">
                        <input type="hidden" name="importacion_id" value="<?= (int) $load['id'] ?>">
                        <input type="hidden" name="cliente_codigo" value="<?= e($item['cliente_codigo']) ?>">
                        <input type="hidden" name="documento" value="<?= e($item['documento']) ?>">
                        <input type="date" name="fecha_ingreso" min="1000-01-01" max="9999-12-31" value="<?= e($item['fecha_ingreso'] ?? '') ?>" aria-label="Fecha de Ingreso en Banco del documento <?= e($item['documento']) ?>">
                        <button type="submit">Guardar</button>
                    </form>
                    <?php else: ?>
                    <?= $item['fecha_ingreso'] === null ? '—' : e($item['fecha_ingreso']) ?>
                    <?php endif; ?>
                </td>
                <?php if ($allCurrencies): ?>
                    <td><?= e(dineroCobranzas($item['cargo_pen'], 'PEN')) ?></td><td><?= e(dineroCobranzas($item['abono_pen'], 'PEN')) ?></td><td><?= e(dineroCobranzas($item['saldo_pen'], 'PEN')) ?></td>
                    <td><?= e(dineroCobranzas($item['cargo_usd'], 'USD')) ?></td><td><?= e(dineroCobranzas($item['abono_usd'], 'USD')) ?></td><td><?= e(dineroCobranzas($item['saldo_usd'], 'USD')) ?></td>
                <?php else: ?>
                    <td><?= e(dineroCobranzas($item[$charge], $currency)) ?></td><td><?= e(dineroCobranzas($item[$credit], $currency)) ?></td><td><?= e(dineroCobranzas($item[$balance], $currency)) ?></td>
                <?php endif; ?>
                <td><?= e($item['referencia']) ?></td>
            </tr><?php endforeach; ?></tbody>
        </table>
    </div>
    <?php if (!$rows): ?><p class="recurring-empty">No se encontraron documentos para estos filtros.</p><?php endif; ?>
    <?php if ($detail !== '') { $baseQuery += ['detalle' => $detail, 'detalle_moneda' => $detailCurrency]; } ?>
    <div class="recurring-pagination">
        <?php if ($pageNumber > 1): ?><a href="?<?= e(http_build_query($baseQuery + ['pagina' => $pageNumber - 1])) ?>#detalle-documentos">Anterior</a><?php endif; ?>
        <span>Página <?= $pageNumber ?></span>
        <?php if ($pageNumber * 50 < $count): ?><a href="?<?= e(http_build_query($baseQuery + ['pagina' => $pageNumber + 1])) ?>#detalle-documentos">Siguiente</a><?php endif; ?>
    </div>
</section>
<?php endif; ?>
<?php portalEnd(); ?>
