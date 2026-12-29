<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/cobranzas-datos.php';
exigirPermiso('Cobranzas', 'ver');

$peruTimezone = new DateTimeZone('America/Lima');
$today = new DateTimeImmutable('today', $peruTimezone);
$generatedAt = new DateTimeImmutable('now', $peruTimezone);
$weekStart = $today->modify('monday this week');
$from = $_GET['desde'] ?? $weekStart->format('Y-m-d');
$to = $_GET['hasta'] ?? $weekStart->modify('+6 days')->format('Y-m-d');
$search = $_GET['cliente'] ?? '';
$clientCode = $_GET['cliente_codigo'] ?? '';
$validDate = static function (mixed $value): bool {
    if (!is_string($value) || preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $parts) !== 1) {
        return false;
    }
    return (int) $parts[1] >= 1000 && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
};
if (!$validDate($from) || !$validDate($to) || $from > $to
    || !is_string($search) || mb_strlen($search) > 100
    || !is_string($clientCode) || mb_strlen($clientCode) > 100
) {
    http_response_code(400);
    exit('Selecciona un período y un cliente válidos.');
}
$search = trim($search);

try {
    $clientOptions = clientesHistoricosCobranzas($db);
    $documents = documentosPagadosCobranzas($db, $from, $to, $search, $clientCode);
} catch (PDOException $exception) {
    error_log('Smart Business reporte de pagos: ' . $exception->getMessage());
    http_response_code(503);
    exit('No se pudo consultar el reporte de pagos. Contacta al administrador.');
}

$clients = [];
$reportTotals = ['pen_centimos' => 0, 'usd_centimos' => 0];
foreach ($documents as $document) {
    $code = $document['cliente_codigo'];
    if (!isset($clients[$code])) {
        $clients[$code] = ['documentos' => [], 'pen_centimos' => 0, 'usd_centimos' => 0];
    }
    $penCentimos = (int) round((float) $document['monto_pagado_pen'] * 100);
    $usdCentimos = (int) round((float) $document['monto_pagado_usd'] * 100);
    $clients[$code]['documentos'][] = $document;
    $clients[$code]['pen_centimos'] += $penCentimos;
    $clients[$code]['usd_centimos'] += $usdCentimos;
    $reportTotals['pen_centimos'] += $penCentimos;
    $reportTotals['usd_centimos'] += $usdCentimos;
}
$formatDate = static function (string $value): string {
    return (new DateTimeImmutable($value))->format('d/m/Y');
};

portalStart('Reporte de pagos');
?>
<section class="statement-page statement-payments-report">
    <div class="statement-actions statement-no-print">
        <button type="button" class="statement-print" hidden>Imprimir / Guardar PDF</button>
    </div>
    <header class="statement-header">
        <?php portalBrand(); ?>
        <div class="statement-title">
            <p class="statement-eyebrow">Cobranzas</p>
            <h1>Reporte de pagos</h1>
            <p>Generado el <?= e($generatedAt->format('d/m/Y H:i')) ?></p>
        </div>
    </header>
    <form method="get" class="card recurring-filters recurring-search statement-no-print">
        <label>Desde <input type="date" name="desde" min="1000-01-01" max="9999-12-31" value="<?= e($from) ?>" required></label>
        <label>Hasta <input type="date" name="hasta" min="1000-01-01" max="9999-12-31" value="<?= e($to) ?>" required></label>
        <label>Cliente o RUC / código <input type="search" name="cliente" maxlength="100" value="<?= e($search) ?>"></label>
        <label>Seleccionar cliente
            <select name="cliente_codigo">
                <option value="">Todos los clientes</option>
                <?php if ($clientCode !== '' && !in_array($clientCode, array_column($clientOptions, 'cliente_codigo'), true)): ?><option value="<?= e($clientCode) ?>" selected><?= e($clientCode) ?> (sin datos)</option><?php endif; ?>
                <?php foreach ($clientOptions as $option): ?><option value="<?= e($option['cliente_codigo']) ?>"<?= $clientCode === $option['cliente_codigo'] ? ' selected' : '' ?>><?= e($option['cliente_nombre'] . ' (' . $option['cliente_codigo'] . ')') ?></option><?php endforeach; ?>
            </select>
        </label>
        <button type="submit">Consultar</button>
    </form>
    <section class="statement-client" aria-label="Datos del reporte">
        <div>
            <h2>Fecha de ingreso en banco</h2>
            <p>Del <?= e($formatDate($from)) ?> al <?= e($formatDate($to)) ?></p>
            <p><strong>Cliente o código:</strong> <?= $search === '' ? 'Todos' : e($search) ?></p>
            <p><strong>Cliente seleccionado:</strong> <?= $clientCode === '' ? 'Todos' : e($clientCode) ?></p>
        </div>
        <div>
            <h2>Resultados</h2>
            <p><?= count($clients) ?> cliente(s), <?= count($documents) ?> partida(s).</p>
            <p>Solo documentos marcados «Pagado» con fecha de banco en el período.</p>
        </div>
    </section>
    <p class="statement-note">Si el documento sigue en la última carga, los totales suman el abono (A) reportado en ella. Si ya no aparece, se considera pagado por completo y se suma su cargo total. En ambos casos se muestran los importes por separado en soles y dólares. Un documento puede contener varias partidas. La ausencia se valida con la última carga completa.</p>
    <section class="statement-balances statement-no-print" aria-label="Totales de saldos reportados">
        <article class="statement-balance">
            <h2>Total general de saldos reportados</h2>
            <dl>
                <div><dt>Soles</dt><dd><?= e(dineroCobranzas($reportTotals['pen_centimos'] / 100, 'PEN')) ?></dd></div>
                <div><dt>Dólares</dt><dd><?= e(dineroCobranzas($reportTotals['usd_centimos'] / 100, 'USD')) ?></dd></div>
            </dl>
        </article>
    </section>
    <?php if (!$clients): ?>
        <p>No hay pagos registrados con estos filtros.</p>
    <?php endif; ?>
    <?php foreach ($clients as $clientTotals): $clientDocuments = $clientTotals['documentos']; $client = $clientDocuments[0]; ?>
    <section class="statement-movements">
        <h2><?= e($client['cliente_nombre']) ?> (<?= e($client['cliente_codigo']) ?>)</h2>
        <div class="table-wrap">
            <table class="statement-table statement-payments-table">
                <thead><tr><th>Ingreso en banco</th><th>Documento / orden</th><th>Emisión</th><th>Última carga</th><th>Soles<br><small>Cargo / abono / saldo</small></th><th>Dólares<br><small>Cargo / abono / saldo</small></th></tr></thead>
                <tbody>
                <?php foreach ($clientDocuments as $document): ?>
                <tr>
                    <td><?= e($formatDate($document['fecha_ingreso'])) ?></td>
                    <td><?= e($document['documento']) ?><?php if ($document['orden'] !== ''): ?><br><small>Orden: <?= e($document['orden']) ?></small><?php endif; ?></td>
                    <td><?= e($formatDate($document['emision'])) ?></td>
                    <td><?= e($formatDate($document['carga_creada_en'])) ?></td>
                    <td class="statement-amounts"><span>C: <?= e(dineroCobranzas($document['cargo_pen'], 'PEN')) ?></span><span>A: <?= e(dineroCobranzas($document['abono_pen'], 'PEN')) ?></span><strong>S: <?= e(dineroCobranzas($document['saldo_pen'], 'PEN')) ?></strong><?php if ((int) $document['pago_completo'] === 1): ?><small>Pago completo por ausencia</small><?php endif; ?></td>
                    <td class="statement-amounts"><span>C: <?= e(dineroCobranzas($document['cargo_usd'], 'USD')) ?></span><span>A: <?= e(dineroCobranzas($document['abono_usd'], 'USD')) ?></span><strong>S: <?= e(dineroCobranzas($document['saldo_usd'], 'USD')) ?></strong></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr>
                    <th colspan="4" scope="row">Total de saldos reportados</th>
                    <td class="statement-amounts"><strong><?= e(dineroCobranzas($clientTotals['pen_centimos'] / 100, 'PEN')) ?></strong></td>
                    <td class="statement-amounts"><strong><?= e(dineroCobranzas($clientTotals['usd_centimos'] / 100, 'USD')) ?></strong></td>
                </tr></tfoot>
            </table>
        </div>
    </section>
    <?php endforeach; ?>
    <?php if (count($clients) !== 1): ?>
    <section class="statement-balances statement-print-only" aria-label="Totales de saldos reportados">
        <article class="statement-balance">
            <h2>Total general de saldos reportados</h2>
            <dl>
                <div><dt>Soles</dt><dd><?= e(dineroCobranzas($reportTotals['pen_centimos'] / 100, 'PEN')) ?></dd></div>
                <div><dt>Dólares</dt><dd><?= e(dineroCobranzas($reportTotals['usd_centimos'] / 100, 'USD')) ?></dd></div>
            </dl>
        </article>
    </section>
    <?php endif; ?>
</section>
<?php portalEnd(); ?>
