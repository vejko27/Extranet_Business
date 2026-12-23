<?php
declare(strict_types=1);

if (!isset($clients, $types, $answers, $statuses, $canCreate, $canEdit, $canArchive, $listTitle, $emptyMessage)) {
    http_response_code(404);
    exit;
}

?>
<section class="card clients-card">
    <h2 id="clientes-registrados-title"><?= e($listTitle) ?></h2>
    <?php if (!$clients): ?>
        <p class="muted"><?= e($emptyMessage) ?></p>
    <?php else: ?>
    <?php require __DIR__ . '/clientes-buscador.php'; ?>
    <div class="table-wrap clients-list-scroll" role="region" aria-label="Listado de clientes" tabindex="0">
        <table class="clients-table" id="clients-active-table">
            <thead><tr>
                <th scope="col">N.º</th><th scope="col">Razón social</th><th scope="col">RUC</th>
                <th scope="col">Tipo</th><th scope="col">Certificado</th><th scope="col">Acuerdo de seguridad</th>
                <th scope="col">DDJJ</th><th scope="col">Estado</th>
                <?php if ($canEdit || $canArchive): ?><th scope="col">Acciones</th><?php endif; ?>
            </tr></thead>
            <tbody>
            <?php foreach ($clients as $index => $client): ?>
                <tr data-name="<?= e($client['razon_social']) ?>" data-ruc="<?= e($client['ruc']) ?>" data-certificate="<?= e($client['certificado']) ?>" data-year="<?= $client['fecha_registro'] !== null ? e(substr($client['fecha_registro'], 0, 4)) : '' ?>" data-month="<?= $client['fecha_registro'] !== null ? e(substr($client['fecha_registro'], 0, 7)) : '' ?>" data-type="<?= e($client['tipo'] === '' ? 'sin_indicar' : $client['tipo']) ?>" data-state="<?= e($client['estado'] === '' ? 'sin_indicar' : $client['estado']) ?>">
                    <td data-label="N.º"><?= $index + 1 ?></td>
                    <td data-label="Razón social"><?= e($client['razon_social']) ?></td>
                    <td data-label="RUC"><?= $client['ruc'] !== '' ? e($client['ruc']) : '—' ?></td>
                    <td data-label="Tipo"><?= e($types[$client['tipo']] ?? $client['tipo']) ?></td>
                    <td data-label="Certificado"><?= $client['certificado'] !== '' ? e($client['certificado']) : '—' ?></td>
                    <td data-label="Acuerdo de seguridad"><?php clientBadge($client['acuerdo_seguridad'], $answers); ?></td>
                    <td data-label="DDJJ"><?php clientBadge($client['ddjj'], $answers); ?></td>
                    <td data-label="Estado"><?php clientBadge($client['estado'], $statuses); ?><?php if ($client['estado'] === 'pendiente'): ?><small class="clients-pending-reason">Motivo: <?= $client['motivo_pendiente'] !== '' ? e($client['motivo_pendiente']) : 'Sin registrar' ?></small><?php endif; ?></td>
                    <?php if ($canEdit || $canArchive): ?>
                    <td data-label="Acciones"><div class="actions client-row-actions">
                        <?php if ($canEdit): ?>
                            <a class="icon-action icon-action-download"
                                href="clientes.php?editar=<?= (int) $client['id'] ?>"
                                title="Editar / Edit" aria-label="Editar <?= e($client['razon_social']) ?> / Edit client">
                                <svg viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="m14 5 5 5M4 20l4.5-1 10-10a2.1 2.1 0 0 0-3-3l-10 10L4 20Z"></path>
                                    <path d="m13.5 7.5 3 3"></path>
                                </svg>
                            </a>
                        <?php endif; ?>
                        <?php if ($canArchive): ?>
                        <form method="post" class="inline" data-confirm="<?= e('¿Archivar a ' . $client['razon_social'] . '? Podrás restaurarlo desde Clientes archivados.') ?>">
                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                            <input type="hidden" name="accion" value="archivar">
                            <input type="hidden" name="id" value="<?= (int) $client['id'] ?>">
                            <button type="submit" class="icon-action icon-action-delete"
                                title="Archivar / Archive"
                                aria-label="Borrar <?= e($client['razon_social']) ?> / Archive client">
                                <svg viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="M4 7h16M9 7V4h6v3m3 0-1 13H7L6 7m4 4v5m4-5v5"></path>
                                </svg>
                            </button>
                        </form>
                        <?php endif; ?>
                    </div></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>
