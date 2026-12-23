<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/clientes-comunes.php';

$permissions = permisosClientes();
if (!$permissions['ver']) {
    http_response_code(403);
    exit('Acceso denegado.');
}
$canCreate = $permissions['crear'];
$canEdit = $permissions['editar'];
$canArchive = $permissions['eliminar'];
$values = [
    'razon_social' => '', 'ruc' => '', 'tipo' => '', 'certificado' => '',
    'acuerdo_seguridad' => '', 'ddjj' => '', 'estado' => '', 'motivo_pendiente' => '',
];
$notice = $_SESSION['clientes_notice'] ?? '';
unset($_SESSION['clientes_notice']);
$error = '';
$editing = null;
$registerOpen = is_string($_GET['registrar'] ?? null) && $_GET['registrar'] === '1';

function clientPostString(string $name): string
{
    return is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : '';
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!validCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            exit('La sesión del formulario ha caducado. Vuelve a cargar la página.');
        }
        $action = clientPostString('accion');
        if (($action === 'crear' && !$canCreate) || ($action === 'editar' && !$canEdit)
            || (in_array($action, ['archivar', 'restaurar'], true) && !$canArchive)
            || !in_array($action, ['crear', 'editar', 'archivar', 'restaurar'], true)
        ) {
            http_response_code(403);
            exit('Acceso denegado.');
        }
        if ($action === 'archivar' || $action === 'restaurar') {
            $idInput = clientPostString('id');
            $id = ctype_digit($idInput) ? (int) $idInput : 0;
            $archived = $action === 'archivar' ? 1 : 0;
            $statement = $db->prepare('UPDATE clientes SET archivado = ? WHERE id = ? AND archivado = ?');
            $statement->execute([$archived, $id, 1 - $archived]);
            if ($statement->rowCount() !== 1) {
                http_response_code(409);
                exit('El cliente no existe o ya cambió de estado. Vuelve a cargar la página.');
            }
            $_SESSION['clientes_notice'] = $archived
                ? 'Cliente archivado. Puedes restaurarlo desde Clientes archivados.'
                : 'Cliente restaurado correctamente.';
            header('Location: clientes.php', true, 303);
            exit;
        }
        if ($action === 'editar') {
            $idInput = clientPostString('id');
            $id = ctype_digit($idInput) ? (int) $idInput : 0;
            $statement = $db->prepare('SELECT * FROM clientes WHERE id = ? AND archivado = 0');
            $statement->execute([$id]);
            $editing = $statement->fetch();
            if (!$editing) {
                http_response_code(404);
                exit('Cliente no encontrado.');
            }
        }
        foreach (array_keys($values) as $key) {
            $values[$key] = clientPostString($key);
        }
        if ($values['razon_social'] === '' || strlen($values['razon_social']) > 200
            || strlen($values['ruc']) > 30 || strlen($values['certificado']) > 100
            || !array_key_exists($values['tipo'], $types)
            || (!array_key_exists($values['certificado'], $certificates)
                && (!$editing || $values['certificado'] !== $editing['certificado']))
            || !array_key_exists($values['acuerdo_seguridad'], $answers)
            || !array_key_exists($values['ddjj'], $answers)
            || !array_key_exists($values['estado'], $statuses)
            || mb_strlen($values['motivo_pendiente']) > 500
            || (!array_key_exists($values['motivo_pendiente'], $pendingReasons)
                && (!$editing || $values['motivo_pendiente'] !== $editing['motivo_pendiente']))
            || ($values['estado'] === 'pendiente' && $values['motivo_pendiente'] === '')
        ) {
            $error = 'Revisa los datos del cliente. Selecciona un motivo válido si la homologación está pendiente.';
        } else {
            $lockName = 'clientes:' . substr(hash('sha256', (string) $db->query('SELECT DATABASE()')->fetchColumn()), 0, 40);
            $statement = $db->prepare('SELECT GET_LOCK(?, 10)');
            $statement->execute([$lockName]);
            if ((int) $statement->fetchColumn() !== 1) {
                throw new RuntimeException('No se pudo obtener el bloqueo para guardar el cliente.');
            }
            try {
                if ($editing) {
                    $statement = $db->prepare('SELECT * FROM clientes WHERE id = ? AND archivado = 0');
                    $statement->execute([$id]);
                    $editing = $statement->fetch();
                    if (!$editing) {
                        throw new UnexpectedValueException('El cliente ya no está disponible para editar. Vuelve a cargar la página.');
                    }
                }
                $duplicate = clientDuplicate($db, $values, $editing ?: null);
                if ($duplicate !== null) {
                    $error = 'Ya existe un cliente con la misma razón social o RUC.';
                    if ((int) $duplicate['archivado'] === 1) {
                        $error .= ' El cliente está archivado; solicita su restauración en lugar de registrarlo de nuevo.';
                    }
                } elseif ($action === 'crear') {
                    $statement = $db->prepare(
                        'INSERT INTO clientes (razon_social, ruc, tipo, certificado, acuerdo_seguridad, ddjj, estado, motivo_pendiente, fecha_registro)
                         VALUES (:razon_social, :ruc, :tipo, :certificado, :acuerdo_seguridad, :ddjj, :estado, :motivo_pendiente, CURRENT_TIMESTAMP)'
                    );
                    $statement->execute($values);
                } else {
                    $statement = $db->prepare(
                        'UPDATE clientes SET razon_social = :razon_social, ruc = :ruc, tipo = :tipo,
                         certificado = :certificado, acuerdo_seguridad = :acuerdo_seguridad,
                         ddjj = :ddjj, estado = :estado, motivo_pendiente = :motivo_pendiente WHERE id = :id AND archivado = 0'
                    );
                    $statement->execute($values + ['id' => $id]);
                    if ($statement->rowCount() === 0) {
                        $statement = $db->prepare('SELECT id FROM clientes WHERE id = ? AND archivado = 0');
                        $statement->execute([$id]);
                        if (!$statement->fetch()) {
                            throw new UnexpectedValueException('El cliente ya no está disponible para editar. Vuelve a cargar la página.');
                        }
                    }
                }
            } finally {
                $statement = $db->prepare('SELECT RELEASE_LOCK(?)');
                $statement->execute([$lockName]);
                if ((int) $statement->fetchColumn() !== 1) {
                    throw new RuntimeException('No se pudo liberar el bloqueo para guardar el cliente.');
                }
            }
        }
        if ($error === '') {
            $_SESSION['clientes_notice'] = 'Cliente guardado correctamente.';
            header('Location: clientes.php', true, 303);
            exit;
        }
    } elseif (isset($_GET['editar'])) {
        if (!$canEdit) {
            http_response_code(403);
            exit('Acceso denegado.');
        }
        $editInput = is_string($_GET['editar']) ? $_GET['editar'] : '';
        $statement = $db->prepare('SELECT * FROM clientes WHERE id = ? AND archivado = 0');
        $statement->execute([ctype_digit($editInput) ? (int) $editInput : 0]);
        $editing = $statement->fetch();
        if (!$editing) {
            http_response_code(404);
            exit('Cliente no encontrado.');
        }
        foreach (array_keys($values) as $key) {
            $values[$key] = $editing[$key];
        }
    }
    $clients = $db->query('SELECT c.* FROM clientes c WHERE c.archivado = 0 ORDER BY c.razon_social, c.id')->fetchAll();
    $archivedClients = $canArchive
        ? $db->query('SELECT id, razon_social, ruc FROM clientes WHERE archivado = 1 ORDER BY razon_social, id')->fetchAll()
        : [];
} catch (UnexpectedValueException $exception) {
    http_response_code(409);
    exit($exception->getMessage());
} catch (PDOException | RuntimeException $exception) {
    error_log('Smart Business clientes: ' . $exception->getMessage());
    http_response_code(503);
    exit('No fue posible administrar los clientes. Contacta al administrador.');
}

portalStart('Clientes');
?>
<div class="clients-header">
    <?php portalBrand(); ?>
    <div>
        <h1>Listado de clientes Smart Business</h1>
        <p><?= $canCreate || $canEdit || $canArchive ? 'Consulta y administra' : 'Consulta' ?> los clientes del área comercial.</p>
    </div>
</div>
<?php require __DIR__ . '/clientes-dashboard.php'; ?>
<?php if ($notice !== ''): ?><p class="notice" role="status"><?= e($notice) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>

<?php if ($editing || $canCreate): ?>
<section class="card clients-card clients-register-card" id="registrar-cliente">
    <details class="clients-register-details"<?= $editing || $error !== '' || $registerOpen ? ' open' : '' ?>>
    <summary>
        <span class="clients-register-chevron" aria-hidden="true"></span>
        <?= $editing ? 'Editar cliente / Edit client' : 'Formulario de clientes / Client form' ?>
    </summary>
    <div class="clients-register-body">
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="accion" value="<?= $editing ? 'editar' : 'crear' ?>">
        <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>
        <div class="clients-fields">
            <label>Razón social <input name="razon_social" maxlength="200" required value="<?= e($values['razon_social']) ?>"></label>
            <label>RUC <input name="ruc" maxlength="30" value="<?= e($values['ruc']) ?>"></label>
            <label>Tipo
                <select name="tipo">
                    <?php foreach ($types as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= $values['tipo'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Certificado
                <select name="certificado">
                    <?php foreach ($certificates as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= $values['certificado'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                    <?php if ($editing && !array_key_exists($editing['certificado'], $certificates)): ?>
                        <option value="<?= e($editing['certificado']) ?>" <?= $values['certificado'] === $editing['certificado'] ? 'selected' : '' ?>><?= e($editing['certificado']) ?> (existente)</option>
                    <?php endif; ?>
                </select>
            </label>
            <label>Acuerdo de seguridad
                <select name="acuerdo_seguridad">
                    <?php foreach ($answers as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= $values['acuerdo_seguridad'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>DDJJ
                <select name="ddjj">
                    <?php foreach ($answers as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= $values['ddjj'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Estado
                <select name="estado">
                    <?php foreach ($statuses as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= $values['estado'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Motivo de homologación pendiente
                <select name="motivo_pendiente">
                    <?php foreach ($pendingReasons as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= $values['motivo_pendiente'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                    <?php if ($editing && !array_key_exists($editing['motivo_pendiente'], $pendingReasons)): ?>
                        <option value="<?= e($editing['motivo_pendiente']) ?>" <?= $values['motivo_pendiente'] === $editing['motivo_pendiente'] ? 'selected' : '' ?>><?= e($editing['motivo_pendiente']) ?> (existente)</option>
                    <?php endif; ?>
                </select>
            </label>
        </div>
        <div class="clients-form-actions">
            <button type="submit"><?= $editing ? 'Guardar cambios' : 'Registrar cliente' ?></button>
            <?php if ($editing): ?><a class="button button-secondary" href="clientes.php">Cancelar edición</a><?php endif; ?>
        </div>
        <p class="muted">La razón social es obligatoria. No se permiten clientes con la misma razón social o RUC, incluso si están archivados. Si el estado es «Pendiente», indica también el motivo. El estado se selecciona manualmente.</p>
    </form>
    </div>
    </details>
</section>
<?php endif; ?>

<?php
$listTitle = 'Clientes registrados';
$emptyMessage = 'Aún no hay clientes registrados.';
$clientFilters = true;
require __DIR__ . '/clientes-listado.php';
?>
<?php if ($canArchive): ?>
<section class="card clients-card">
    <details class="clients-archived">
        <summary>Clientes archivados (<?= count($archivedClients) ?>)</summary>
        <?php if (!$archivedClients): ?>
            <p class="muted">No hay clientes archivados.</p>
        <?php else: ?>
        <p class="muted">Los clientes archivados no aparecen en el listado principal.</p>
        <div class="table-wrap">
            <table class="clients-table">
                <thead><tr><th scope="col">Razón social</th><th scope="col">RUC</th><th scope="col">Acciones</th></tr></thead>
                <tbody>
                <?php foreach ($archivedClients as $client): ?>
                    <tr>
                        <td data-label="Razón social"><?= e($client['razon_social']) ?></td>
                        <td data-label="RUC"><?= $client['ruc'] !== '' ? e($client['ruc']) : '—' ?></td>
                        <td data-label="Acciones">
                            <form method="post" class="inline">
                                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                <input type="hidden" name="accion" value="restaurar">
                                <input type="hidden" name="id" value="<?= (int) $client['id'] ?>">
                                <button type="submit" aria-label="Restaurar <?= e($client['razon_social']) ?>">Restaurar</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </details>
</section>
<?php endif; ?>
<?php portalEnd(); ?>
