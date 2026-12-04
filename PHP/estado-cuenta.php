<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/cobranzas-datos.php';
exigirPermiso('Cobranzas', 'ver');

$loadValue = $_GET['carga'] ?? null;
$clientCode = $_GET['cliente'] ?? null;
if (!is_string($loadValue) || !ctype_digit($loadValue) || (int) $loadValue < 1
    || !is_string($clientCode) || $clientCode === '' || mb_strlen($clientCode) > 100
) {
    http_response_code(400);
    exit('Selecciona una carga y un cliente válidos.');
}

try {
    $load = cargaCobranzas(cargasCobranzas($db), $loadValue);
    if ($load === null) {
        http_response_code(404);
        exit('La carga seleccionada no existe.');
    }

    $summaryStatement = $db->prepare("SELECT MIN(cliente_nombre) AS cliente_nombre, COUNT(*) AS documentos,
        COALESCE(SUM(cargo_pen), 0) AS cargos_pen,
        COALESCE(SUM(abono_pen), 0) AS abonos_pen,
        COALESCE(SUM(saldo_pen), 0) AS saldo_pen,
        COALESCE(SUM(CASE WHEN saldo_pen > 0 THEN saldo_pen ELSE 0 END), 0) AS deuda_pen,
        COALESCE(SUM(CASE WHEN saldo_pen > 0 AND vencimiento_documento < CURDATE() THEN saldo_pen ELSE 0 END), 0) AS vencido_pen,
        COALESCE(SUM(CASE WHEN saldo_pen < 0 THEN saldo_pen ELSE 0 END), 0) AS favor_pen,
        COALESCE(SUM(cargo_usd), 0) AS cargos_usd,
        COALESCE(SUM(abono_usd), 0) AS abonos_usd,
        COALESCE(SUM(saldo_usd), 0) AS saldo_usd,
        COALESCE(SUM(CASE WHEN saldo_usd > 0 THEN saldo_usd ELSE 0 END), 0) AS deuda_usd,
        COALESCE(SUM(CASE WHEN saldo_usd > 0 AND vencimiento_documento < CURDATE() THEN saldo_usd ELSE 0 END), 0) AS vencido_usd,
        COALESCE(SUM(CASE WHEN saldo_usd < 0 THEN saldo_usd ELSE 0 END), 0) AS favor_usd
        FROM cobranzas_documentos WHERE importacion_id = ? AND cliente_codigo = ?");
    $summaryStatement->execute([(int) $load['id'], $clientCode]);
    $summary = $summaryStatement->fetch();
    if (!$summary || (int) $summary['documentos'] === 0) {
        http_response_code(404);
        exit('El cliente no aparece en la carga seleccionada.');
    }

    $documentsStatement = $db->prepare("SELECT d.emision, d.vencimiento_documento, d.documento, d.orden, d.referencia,
        d.cargo_pen, d.abono_pen, d.saldo_pen, d.cargo_usd, d.abono_usd, d.saldo_usd,
        CASE WHEN d.vencimiento_documento < CURDATE() AND (d.saldo_pen > 0 OR d.saldo_usd > 0) THEN 1 ELSE 0 END AS esta_vencido,
        COALESCE(ep.estado_pago, 'Pendiente') AS estado_pago
        FROM cobranzas_documentos d
        LEFT JOIN cobranzas_estados_pago ep
            ON ep.cliente_codigo = d.cliente_codigo AND ep.documento = d.documento
        WHERE d.importacion_id = ? AND d.cliente_codigo = ?
        ORDER BY esta_vencido DESC,
            CASE WHEN d.vencimiento_documento < CURDATE() AND (d.saldo_pen > 0 OR d.saldo_usd > 0) THEN d.vencimiento_documento END,
            d.emision, d.id");
    $documentsStatement->execute([(int) $load['id'], $clientCode]);
    $documents = $documentsStatement->fetchAll();
} catch (InvalidArgumentException $exception) {
    http_response_code(400);
    exit(e($exception->getMessage()));
} catch (PDOException $exception) {
    error_log('Smart Business estado de cuenta de cobranzas: ' . $exception->getMessage());
    http_response_code(503);
    exit('No se pudo generar el estado de cuenta. Contacta al administrador.');
}

$formatDate = static function (?string $value): string {
    return $value === null ? '—' : (new DateTimeImmutable($value))->format('d/m/Y');
};

portalStart('Estado de cuenta de ' . $summary['cliente_nombre']);
?>
<section class="statement-page">
    <div class="statement-actions statement-no-print">
        <a class="button button-secondary" href="cobranzas.php?<?= e(http_build_query(['carga' => $load['id']])) ?>">Volver a Cobranzas</a>
        <button type="button" class="statement-print" hidden>Imprimir / Guardar PDF</button>
    </div>
    <header class="statement-header">
        <?php portalBrand(); ?>
        <div class="statement-title">
            <p class="statement-eyebrow">Cobranzas</p>
            <h1>Estado de cuenta</h1>
            <p>Generado el <?= e(date('d/m/Y')) ?></p>
            <div class="statement-overdue-highlight" aria-label="Deuda vencida por moneda">
                <span>Deuda vencida</span>
                <strong><?= e(dineroCobranzas($summary['vencido_pen'], 'PEN')) ?></strong>
                <strong><?= e(dineroCobranzas($summary['vencido_usd'], 'USD')) ?></strong>
            </div>
        </div>
    </header>

    <section class="statement-client" aria-label="Datos del cliente y del reporte">
        <div>
            <h2><?= e($summary['cliente_nombre']) ?></h2>
            <p><strong>Código / RUC:</strong> <?= e($clientCode) ?></p>
            <p><strong>Documentos:</strong> <?= (int) $summary['documentos'] ?></p>
        </div>
        <div>
            <h2>Datos del reporte</h2>
            <p><strong>Período:</strong> <?= e($load['desde']) ?> al <?= e($load['hasta']) ?></p>
            <p><strong>Archivo:</strong> <?= e($load['archivo']) ?></p>
            <p><strong>Cargado:</strong> <?= e($load['creado_en']) ?></p>
        </div>
    </section>

    <section class="statement-balances" aria-label="Resumen de saldos">
        <?php foreach (['PEN' => 'Soles', 'USD' => 'Dólares'] as $currency => $label):
            $suffix = strtolower($currency);
        ?>
        <article class="statement-balance">
            <h2><?= e($label) ?></h2>
            <dl>
                <div><dt>Saldo total según reporte</dt><dd><?= e(dineroCobranzas($summary['saldo_' . $suffix], $currency)) ?></dd></div>
                <div><dt>Deuda positiva</dt><dd><?= e(dineroCobranzas($summary['deuda_' . $suffix], $currency)) ?></dd></div>
                <div><dt>Deuda vencida</dt><dd><?= e(dineroCobranzas($summary['vencido_' . $suffix], $currency)) ?></dd></div>
                <div><dt>Saldo a favor</dt><dd><?= e(dineroCobranzas($summary['favor_' . $suffix], $currency)) ?></dd></div>
                <div><dt>Cargos / abonos</dt><dd><?= e(dineroCobranzas($summary['cargos_' . $suffix], $currency)) ?> / <?= e(dineroCobranzas($summary['abonos_' . $suffix], $currency)) ?></dd></div>
            </dl>
        </article>
        <?php endforeach; ?>
    </section>

    <p class="statement-note">Los importes corresponden a la carga seleccionada. El estado de pago es un registro de seguimiento y no modifica los saldos importados. Los saldos en soles y dólares se muestran por separado y no se convierten ni se compensan entre sí.</p>

    <section class="statement-movements" aria-labelledby="statement-movements-title">
        <h2 id="statement-movements-title">Detalle de documentos</h2>
        <div class="table-wrap">
            <table class="statement-table">
                <thead>
                    <tr>
                        <th>Emisión</th>
                        <th>Vencimiento</th>
                        <th>Documento / orden</th>
                        <th>Referencia</th>
                        <th>Soles<br><small>Cargo / abono / saldo</small></th>
                        <th>Dólares<br><small>Cargo / abono / saldo</small></th>
                        <th>Pago</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($documents as $document): ?>
                    <tr<?= (int) $document['esta_vencido'] === 1 ? ' class="statement-overdue-row"' : '' ?>>
                        <td><?= e($formatDate($document['emision'])) ?></td>
                        <td><?= e($formatDate($document['vencimiento_documento'])) ?><?php if ((int) $document['esta_vencido'] === 1): ?><br><strong class="statement-overdue-label">VENCIDO</strong><?php endif; ?></td>
                        <td><?= e($document['documento']) ?><?php if ($document['orden'] !== ''): ?><br><small>Orden: <?= e($document['orden']) ?></small><?php endif; ?></td>
                        <td><?= $document['referencia'] !== '' ? e($document['referencia']) : '—' ?></td>
                        <td class="statement-amounts">
                            <span>C: <?= e(dineroCobranzas($document['cargo_pen'], 'PEN')) ?></span>
                            <span>A: <?= e(dineroCobranzas($document['abono_pen'], 'PEN')) ?></span>
                            <strong>S: <?= e(dineroCobranzas($document['saldo_pen'], 'PEN')) ?></strong>
                        </td>
                        <td class="statement-amounts">
                            <span>C: <?= e(dineroCobranzas($document['cargo_usd'], 'USD')) ?></span>
                            <span>A: <?= e(dineroCobranzas($document['abono_usd'], 'USD')) ?></span>
                            <strong>S: <?= e(dineroCobranzas($document['saldo_usd'], 'USD')) ?></strong>
                        </td>
                        <td><?= e($document['estado_pago']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</section>
<?php portalEnd(); ?>
