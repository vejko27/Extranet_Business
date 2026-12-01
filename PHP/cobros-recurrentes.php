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
    try {
        require __DIR__ . '/cobranzas-importar.php';
        if (!extension_loaded('gd') || !extension_loaded('zip')) {
            throw new RuntimeException('El servidor necesita las extensiones PHP gd y zip para importar Excel.');
        }
        $id = importarCobranzas($db, $_FILES['archivo'] ?? [], (int) $_SESSION['id_usuario']);
        $_SESSION['cobranzas_importada'] = $id;
        header('Location: cobros-recurrentes.php?carga=' . $id, true, 303);
        exit;
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (PDOException | RuntimeException | \PhpOffice\PhpSpreadsheet\Exception $exception) {
        error_log('Smart Business importación de cobranzas: ' . $exception->getMessage());
        $error = 'No se pudo importar el archivo. Verifica la instalación y contacta al administrador.';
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
if (!is_string($currency) || !in_array($currency, ['PEN', 'USD'], true)
    || !is_string($search) || mb_strlen($search) > 100
    || !is_string($state) || !in_array($state, ['todos', 'vencido', 'por_vencer', 'sin_vencimiento', 'favor'], true)
    || !is_string($year) || ($year !== 'todos' && (preg_match('/\A[0-9]{4}\z/', $year) !== 1 || (int) $year < 1000))
    || !is_string($pageValue) || !ctype_digit($pageValue) || (int) $pageValue < 1 || (int) $pageValue > 10000
) {
    http_response_code(400);
    exit('Selecciona filtros válidos.');
}
$pageNumber = (int) $pageValue;
$imported = $load !== null && ($_SESSION['cobranzas_importada'] ?? null) === (int) $load['id'];
unset($_SESSION['cobranzas_importada']);
$rows = [];
$count = 0;
$summary = null;
$years = [];
if ($load !== null) {
    $balance = $currency === 'PEN' ? 'saldo_pen' : 'saldo_usd';
    $charge = $currency === 'PEN' ? 'cargo_pen' : 'cargo_usd';
    $credit = $currency === 'PEN' ? 'abono_pen' : 'abono_usd';
    $where = "importacion_id = :load AND ($balance <> 0 OR $charge <> 0 OR $credit <> 0)";
    $params = [':load' => (int) $load['id']];
    $start = $year === 'todos' ? null : $year . '-01-01';
    $end = $year === 'todos' || $year === '9999' ? null : sprintf('%04d-01-01', (int) $year + 1);
    if ($start !== null) {
        $periodDate = fechaPeriodoCobranzas($currency);
        $where .= " AND ($periodDate) >= :start";
        $params[':start'] = $start;
        if ($end !== null) {
            $where .= " AND ($periodDate) < :end";
            $params[':end'] = $end;
        }
    }
    if (trim($search) !== '') {
        $where .= ' AND (cliente_nombre LIKE :name OR cliente_codigo LIKE :code OR documento LIKE :doc OR orden LIKE :ord)';
        foreach ([':name', ':code', ':doc', ':ord'] as $key) {
            $params[$key] = '%' . trim($search) . '%';
        }
    }
    if ($state === 'vencido') {
        $where .= " AND $balance > 0 AND vencimiento_documento < CURDATE()";
    } elseif ($state === 'por_vencer') {
        $where .= " AND $balance > 0 AND vencimiento_documento >= CURDATE()";
    } elseif ($state === 'sin_vencimiento') {
        $where .= " AND $balance > 0 AND vencimiento_documento IS NULL";
    } elseif ($state === 'favor') {
        $where .= " AND $balance < 0";
    }
    try {
        $years = aniosCobranzas($db, (int) $load['id'], $currency);
        if ($year !== 'todos' && !in_array((int) $year, $years, true)) {
            $years[] = (int) $year;
            rsort($years, SORT_NUMERIC);
        }
        $summary = resumenCobranzas($db, (int) $load['id'], $currency, $start, $end);
        $statement = $db->prepare("SELECT COUNT(*) FROM cobranzas_documentos WHERE $where");
        $statement->execute($params);
        $count = (int) $statement->fetchColumn();
        $offset = ($pageNumber - 1) * 50;
        $statement = $db->prepare("SELECT *, DATEDIFF(CURDATE(), vencimiento_documento) AS dias_vencidos FROM cobranzas_documentos WHERE $where ORDER BY vencimiento_documento IS NULL, vencimiento_documento, id LIMIT 50 OFFSET $offset");
        $statement->execute($params);
        $rows = $statement->fetchAll();
    } catch (PDOException $exception) {
        error_log('Smart Business listado de cobranzas: ' . $exception->getMessage());
        http_response_code(503);
        exit('No fue posible consultar los documentos de cobranza.');
    }
}

portalStart('Cobros recurrentes');
?>
<div class="clients-header">
    <?php portalBrand(); ?>
    <div><h1>Cobros recurrentes</h1><p>Cartera de cuentas por cobrar importada desde Excel.</p></div>
</div>
<?php if ($error !== ''): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($imported): ?><p class="notice" role="status">Carga importada correctamente: <?= (int) $load['registros'] ?> documentos.</p><?php endif; ?>
<?php if (puede('Cobranzas', 'crear')): ?>
<section class="card recurring-filters">
    <h2>Subir cartera</h2>
    <p>Selecciona el reporte SIFI de cuentas por cobrar (.xls, máximo 10 MB). Cada carga conserva la anterior y pasa a ser la cartera vigente.</p>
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
<form method="get" class="card recurring-filters recurring-search">
    <label>Carga
        <select name="carga"><?php foreach ($loads as $item): ?><option value="<?= (int) $item['id'] ?>"<?= (int) $item['id'] === (int) $load['id'] ? ' selected' : '' ?>><?= e($item['creado_en'] . ' — ' . $item['archivo']) ?></option><?php endforeach; ?></select>
    </label>
    <label>Moneda <select name="moneda"><option value="PEN"<?= $currency === 'PEN' ? ' selected' : '' ?>>Soles</option><option value="USD"<?= $currency === 'USD' ? ' selected' : '' ?>>Dólares</option></select></label>
    <label>Año <select name="anio"><option value="todos">Todos</option><?php foreach ($years as $optionYear): ?><option value="<?= $optionYear ?>"<?= $year === (string) $optionYear ? ' selected' : '' ?>><?= $optionYear ?></option><?php endforeach; ?></select></label>
    <label>Buscar cliente, código, documento u orden <input type="search" name="buscar" value="<?= e($search) ?>" maxlength="100"></label>
    <label>Estado <select name="estado"><option value="todos">Todos</option><option value="vencido"<?= $state === 'vencido' ? ' selected' : '' ?>>Vencidos</option><option value="por_vencer"<?= $state === 'por_vencer' ? ' selected' : '' ?>>Por vencer</option><option value="sin_vencimiento"<?= $state === 'sin_vencimiento' ? ' selected' : '' ?>>Sin vencimiento</option><option value="favor"<?= $state === 'favor' ? ' selected' : '' ?>>Saldos a favor</option></select></label>
    <button type="submit">Consultar</button>
</form>
<p class="collections-notice">Año: deudas por vencimiento de la columna D o por emisión si falta; saldos a favor y documentos sin saldo por emisión.</p>
<p class="collections-notice">Resumen de la carga<?= $year === 'todos' ? ' completa' : ' para el año ' . e($year) ?>, sin aplicar la búsqueda ni el estado.</p>
<section class="collections-stats" aria-label="Resumen de la cartera">
    <?php if ($currency === 'PEN'): ?>
        <article class="collections-stat"><div><strong><?= e(dineroCobranzas($summary['saldo_neto'], $currency)) ?></strong><span>Saldo neto (columna S)</span></div></article>
    <?php endif; ?>
    <?php foreach (['deuda' => 'Deuda positiva', 'vencido' => 'Vencido', 'por_vencer' => 'No vencido (incluye hoy)', 'sin_vencimiento' => 'Deuda sin vencimiento', 'favor' => 'Saldos a favor'] as $key => $label): ?>
        <article class="collections-stat"><div><strong><?= e(dineroCobranzas($summary[$key], $currency)) ?></strong><span><?= e($label) ?></span></div></article>
    <?php endforeach; ?>
</section>
<section class="card recurring-list">
    <h2>Documentos (<?= $count ?>)</h2>
    <p class="recurring-scroll-hint">Desliza horizontalmente para ver todas las columnas.</p>
    <div class="table-wrap" role="region" aria-label="Listado de documentos" tabindex="0">
        <table class="recurring-table">
            <thead><tr><th>Cliente / código</th><th>Documento / orden</th><th>Emisión</th><th>Vencimiento (columna D)</th><th>Estado</th><th><?= $currency === 'PEN' ? 'Cargo (Q)' : 'Cargo' ?></th><th><?= $currency === 'PEN' ? 'Abono (R)' : 'Abono' ?></th><th><?= $currency === 'PEN' ? 'Saldo (S)' : 'Saldo' ?></th><th>Referencia</th></tr></thead>
            <tbody><?php foreach ($rows as $item):
                $amount = (float) $item[$balance];
                $status = $amount < 0 ? 'Saldo a favor' : ($amount == 0 ? 'Sin saldo' : ($item['vencimiento_documento'] === null ? 'Sin vencimiento' : ((int) $item['dias_vencidos'] > 0 ? 'Vencido ' . (int) $item['dias_vencidos'] . ' días' : ((int) $item['dias_vencidos'] === 0 ? 'Vence hoy' : 'Por vencer'))));
            ?><tr>
                <td><?= e($item['cliente_nombre']) ?><br><small><?= e($item['cliente_codigo']) ?></small></td>
                <td><?= e($item['documento']) ?><br><small><?= e($item['orden']) ?></small></td>
                <td><?= e($item['emision']) ?></td><td><?= $item['vencimiento_documento'] === null ? '—' : e($item['vencimiento_documento']) ?></td><td><?= e($status) ?></td>
                <td><?= e(dineroCobranzas($item[$charge], $currency)) ?></td><td><?= e(dineroCobranzas($item[$credit], $currency)) ?></td><td><?= e(dineroCobranzas($amount, $currency)) ?></td>
                <td><?= e($item['referencia']) ?></td>
            </tr><?php endforeach; ?></tbody>
        </table>
    </div>
    <?php if (!$rows): ?><p class="recurring-empty">No se encontraron documentos para estos filtros.</p><?php endif; ?>
    <?php $baseQuery = ['carga' => $load['id'], 'moneda' => $currency, 'anio' => $year, 'buscar' => $search, 'estado' => $state]; ?>
    <div class="recurring-pagination">
        <?php if ($pageNumber > 1): ?><a href="?<?= e(http_build_query($baseQuery + ['pagina' => $pageNumber - 1])) ?>">Anterior</a><?php endif; ?>
        <span>Página <?= $pageNumber ?></span>
        <?php if ($pageNumber * 50 < $count): ?><a href="?<?= e(http_build_query($baseQuery + ['pagina' => $pageNumber + 1])) ?>">Siguiente</a><?php endif; ?>
    </div>
</section>
<?php endif; ?>
<?php portalEnd(); ?>
