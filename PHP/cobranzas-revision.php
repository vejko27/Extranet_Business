<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/cobranzas-datos.php';
require __DIR__ . '/cobranzas-importar.php';
require __DIR__ . '/cobranzas-comparacion.php';
exigirPermiso('Cobranzas', 'ver');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigirPermiso('Cobranzas', 'crear');
    if (!validCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('La sesión del formulario ha vencido.');
    }
    if (!isset($_SESSION['cobranzas_revision']) || !is_array($_SESSION['cobranzas_revision'])) {
        http_response_code(400);
        exit('La revisión ha vencido. Vuelve a subir el reporte.');
    }
    if (($_POST['accion'] ?? '') === 'cancelar') {
        unset($_SESSION['cobranzas_revision']);
        header('Location: cobros-recurrentes.php', true, 303);
        exit;
    }
    if (($_POST['accion'] ?? '') !== 'aplicar' || ($_POST['reporte_completo'] ?? '') !== '1') {
        http_response_code(400);
        exit('Confirma que el reporte contiene toda la cartera.');
    }
    try {
        $id = aplicarCobranzas($db, $_SESSION['cobranzas_revision'], (int) $_SESSION['id_usuario']);
        unset($_SESSION['cobranzas_revision']);
        $_SESSION['cobranzas_importada'] = $id;
        header('Location: cobros-recurrentes.php?carga=' . $id, true, 303);
        exit;
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (PDOException | RuntimeException $exception) {
        error_log('Smart Business aplicación de cobranzas: ' . $exception->getMessage());
        $error = 'No se pudo aplicar el reporte. Contacta al administrador.';
    }
}

$pending = !isset($_GET['carga']) && !isset($_GET['historial']) && isset($_SESSION['cobranzas_revision']) && puede('Cobranzas', 'crear');
$rangeInvalid = false;
try {
    $loads = cargasCobranzas($db);
    if ($pending) {
        $prepared = $_SESSION['cobranzas_revision'];
        $after = $prepared['filas'];
        $baseId = $prepared['base'];
        $load = null;
        foreach ($loads as $item) {
            if ((int) $item['id'] === $baseId) {
                $load = $item;
                break;
            }
        }
        if ($baseId !== null && $load === null) {
            throw new InvalidArgumentException('La carga de referencia ya no está disponible. Vuelve a subir el reporte.');
        }
        $rangeInvalid = $load !== null && ($prepared['desde'] > $load['desde'] || $prepared['hasta'] < $load['hasta']);
        $before = $baseId === null ? [] : filasCargaCobranzas($db, $baseId);
    } else {
        $load = cargaCobranzas($loads, $_GET['carga'] ?? null);
        $after = $load === null ? [] : filasCargaCobranzas($db, (int) $load['id']);
        $baseId = null;
        if ($load !== null) {
            foreach ($loads as $index => $item) {
                if ((int) $item['id'] === (int) $load['id'] && isset($loads[$index + 1])) {
                    $baseId = (int) $loads[$index + 1]['id'];
                    break;
                }
            }
        }
        $before = $baseId === null ? [] : filasCargaCobranzas($db, $baseId);
    }
    $changes = compararCobranzas($before, $after);
    $bankDates = $baseId === null ? [] : fechasIngresoCargaCobranzas($db, $baseId);
} catch (InvalidArgumentException $exception) {
    http_response_code(400);
    exit(e($exception->getMessage()));
} catch (PDOException $exception) {
    error_log('Smart Business revisión de cobranzas: ' . $exception->getMessage());
    http_response_code(503);
    exit('No se pudo consultar el historial de cobranzas.');
}

portalStart('Historial de cargas');
?>
<div class="clients-header">
    <?php portalBrand(); ?>
    <div><h1>Historial de cargas</h1><p>Comparación de documentos agrupados por cliente y Operación/Documento.</p></div>
</div>
<?php if ($error !== ''): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($pending): ?>
    <p class="collections-notice">Vista previa de <?= e($prepared['archivo']) ?>, del <?= e($prepared['desde']) ?> al <?= e($prepared['hasta']) ?>. Todavía no modifica la cartera.</p>
    <?php if ($rangeInvalid): ?>
        <p class="notice error" role="alert">El rango del nuevo reporte no cubre todo el rango anterior. No se puede aplicar: genera un reporte completo y vuelve a subirlo.</p>
    <?php endif; ?>
<?php else: ?>
    <form method="get" class="card recurring-filters recurring-search">
        <label>Carga <select name="carga"><?php foreach ($loads as $item): ?><option value="<?= (int) $item['id'] ?>"<?= $load !== null && (int) $item['id'] === (int) $load['id'] ? ' selected' : '' ?>><?= e($item['creado_en'] . ' — ' . $item['archivo']) ?></option><?php endforeach; ?></select></label>
        <button type="submit">Consultar</button>
    </form>
<?php endif; ?>
<p class="collections-notice">Los documentos ausentes con fecha de ingreso en banco muestran la fecha registrada actualmente. Sin esa fecha, las ausencias con deuda positiva se señalan como <strong>pago inferido</strong>, no confirmado. Las fechas pueden cambiar también en el historial de cargas. No se crean abonos ni se modifica la carga anterior. Cambios de código o número de documento pueden aparecer como una ausencia y un documento nuevo.</p>
<?php if (!$pending && $baseId === null): ?><p class="collections-notice">Esta carga no tiene una carga anterior para comparar.</p><?php endif; ?>
<section class="card recurring-list collections-review-list">
    <details>
        <summary>Clientes nuevos (<?= count($changes['clientes_nuevos']) ?>)</summary>
        <?php if ($changes['clientes_nuevos']): ?>
        <ul><?php foreach ($changes['clientes_nuevos'] as $code => $name): ?><li><?= e($name . ' (' . $code . ')') ?></li><?php endforeach; ?></ul>
        <?php else: ?><p>No hay clientes nuevos.</p><?php endif; ?>
    </details>
</section>
<?php foreach (['nuevos' => 'Documentos nuevos', 'modificados' => 'Documentos modificados', 'ausentes' => 'Documentos ausentes'] as $type => $label): ?>
<section class="card recurring-list collections-review-list">
    <h2><?= e($label) ?> (<?= count($changes[$type]) ?>)</h2>
    <?php if (!$changes[$type]): ?><p>No hay documentos en esta categoría.</p><?php endif; ?>
    <?php foreach ($changes[$type] as $change):
        $group = $change['despues'] ?? $change['antes'];
        $key = json_encode([$group['codigo'], $group['documento']], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $bankDate = $type === 'ausentes' ? ($bankDates[$key] ?? null) : null;
        $inferred = $type === 'ausentes' && $bankDate === null && ($group['importes'][2] > 0 || $group['importes'][5] > 0);
    ?>
    <details>
        <summary><?= e($group['nombre'] . ' (' . $group['codigo'] . ') — ' . $group['documento']) ?><?php if ($bankDate !== null): ?> — ausente: ingreso en banco registrado el <?= e((new DateTimeImmutable($bankDate))->format('d/m/Y')) ?><?php elseif ($inferred): ?> — deuda ausente: pago inferido<?php elseif ($type === 'ausentes'): ?> — ausente, sin deuda positiva<?php endif; ?></summary>
        <?php foreach (['antes' => 'Carga anterior', 'despues' => 'Reporte nuevo'] as $side => $sideLabel):
            $version = $change[$side];
            if ($version === null) { continue; }
        ?>
        <p><strong><?= e($sideLabel) ?>:</strong> <?= count($version['filas']) ?> partida(s) · S/ cargo <?= e(cobranzaDecimal($version['importes'][0])) ?>, abono <?= e(cobranzaDecimal($version['importes'][1])) ?>, saldo <?= e(cobranzaDecimal($version['importes'][2])) ?> · US$ cargo <?= e(cobranzaDecimal($version['importes'][3])) ?>, abono <?= e(cobranzaDecimal($version['importes'][4])) ?>, saldo <?= e(cobranzaDecimal($version['importes'][5])) ?></p>
        <div class="table-wrap">
            <table><thead><tr><th>Fila</th><th>Cliente</th><th>Emisión</th><th>Recepción</th><th>Vencimiento</th><th>ETA</th><th>Vencimiento cobro</th><th>Orden</th><th>Master</th><th>House</th><th>Orden compra</th><th>Referencia</th><th>T.C.</th><th>Cargo S/</th><th>Abono S/</th><th>Saldo S/</th><th>Cargo US$</th><th>Abono US$</th><th>Saldo US$</th></tr></thead>
            <tbody><?php foreach ($version['filas'] as $row): ?><tr>
                <?php foreach ([0, 2, 3, 4, 5, 6, 7, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20] as $column): ?><td><?= e($row[$column]) ?></td><?php endforeach; ?>
            </tr><?php endforeach; ?></tbody></table>
        </div>
        <?php endforeach; ?>
    </details>
    <?php endforeach; ?>
</section>
<?php endforeach; ?>
<?php if ($pending): ?>
<form method="post" class="card recurring-filters collections-review-form">
    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
    <label><input type="checkbox" name="reporte_completo" value="1" required> Confirmo que revisé las diferencias y que el reporte contiene toda la cartera.</label>
    <?php if (!$rangeInvalid): ?><button type="submit" name="accion" value="aplicar">Aplicar carga</button><?php endif; ?>
    <button type="submit" name="accion" value="cancelar" formnovalidate>Cancelar revisión</button>
</form>
<?php endif; ?>
<?php portalEnd(); ?>
