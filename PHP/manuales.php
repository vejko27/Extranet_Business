<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/areas.php';
require __DIR__ . '/manuales-pdf.php';
require_once __DIR__ . '/manuales-acceso.php';

$canViewGeneral = puede('Manuales y procedimientos', 'ver');
$canViewOperations = puede('Manuales de Operaciones', 'ver');
if (!$canViewGeneral && !$canViewOperations) {
    http_response_code(403);
    exit('Acceso denegado.');
}
$canAccessAllAreas = $canViewGeneral && puede('Manuales de todas las áreas', 'ver');
$canCreate = $canViewGeneral && puede('Manuales y procedimientos', 'crear');
$canEdit = $canViewGeneral && puede('Manuales y procedimientos', 'editar');
$canDelete = $canViewGeneral && puede('Manuales y procedimientos', 'eliminar');
$isManagement = ($administrarManuales ?? false) === true;
if (($isManagement && !$canCreate && !$canEdit && !$canDelete)
    || (!$isManagement && ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['editar'])))
) {
    http_response_code(403);
    exit('Acceso denegado.');
}
$error = '';
$notice = $_SESSION['manuales_notice'] ?? '';
unset($_SESSION['manuales_notice']);
$editing = null;
$viewing = null;
$pageCount = 0;
$values = ['titulo' => '', 'descripcion' => ''];

function manualString(array $input, string $key): string
{
    return is_string($input[$key] ?? null) ? trim($input[$key]) : '';
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0
        && $_POST === [] && $_FILES === []
    ) {
        http_response_code(413);
        exit('No se recibieron los datos. Comprueba el límite de tamaño de carga del servidor.');
    }
    $statement = $db->prepare('SELECT area FROM usuarios WHERE id = ?');
    $statement->execute([(int) $_SESSION['id_usuario']]);
    $userArea = $statement->fetchColumn();
    $userArea = is_string($userArea) ? $userArea : '';
    $managementAreas = areasManualesPermitidas($areas, $userArea, $canViewGeneral, $canAccessAllAreas, false);
    $availableAreas = $isManagement
        ? $managementAreas
        : areasManualesPermitidas($areas, $userArea, $canViewGeneral, $canAccessAllAreas, $canViewOperations);
    $requestedArea = manualString($_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET, 'area');
    if ($requestedArea !== '' && !isset($availableAreas[$requestedArea])) {
        http_response_code(403);
        exit('No tienes acceso a esta área.');
    }
    $selectedArea = $requestedArea !== '' ? $requestedArea : (array_key_first($availableAreas) ?? '');
    $canDownload = ($canCreate || $canEdit || $canDelete) && isset($managementAreas[$selectedArea]);

    if (isset($_GET['mostrar']) || (isset($_GET['descargar']) && !$canDownload)) {
        http_response_code(403);
        exit('No tienes permiso para descargar el PDF.');
    }

    if (isset($_GET['descargar']) || isset($_GET['pagina'])) {
        $download = isset($_GET['descargar']);
        $idInput = manualString($_GET, $download ? 'descargar' : 'documento');
        $pageInput = manualString($_GET, 'pagina');
        if (!$download && (!ctype_digit($pageInput) || (int) $pageInput < 1)) {
            http_response_code(400);
            exit('Página no válida.');
        }
        $statement = $db->prepare('SELECT archivo FROM manuales WHERE id = ? AND area = ?');
        $statement->execute([ctype_digit($idInput) ? (int) $idInput : 0, $selectedArea]);
        $file = $statement->fetchColumn();
        if ($file === false || $selectedArea === '') {
            http_response_code(404);
            exit('Manual no encontrado.');
        }
        if (!$download) {
            session_write_close();
            $page = (string) (int) $pageInput;
            $file = ejecutarPoppler($file, 'pdftoppm', ['-f', $page, '-l', $page, '-scale-to', '1800', '-singlefile', '-png']);
            header('Content-Type: image/png');
        } else {
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="manual-' . (int) $idInput . '.pdf"');
        }
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header('Cross-Origin-Resource-Policy: same-origin');
        echo $file;
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!validCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            exit('La sesión del formulario ha caducado. Vuelve a cargar la página.');
        }
        $action = manualString($_POST, 'accion');
        if ($selectedArea === '' || !in_array($action, ['crear', 'editar', 'eliminar'], true)
            || ($action === 'crear' && !$canCreate) || ($action === 'editar' && !$canEdit)
            || ($action === 'eliminar' && !$canDelete)
        ) {
            http_response_code(403);
            exit('Acceso denegado.');
        }
        $idInput = manualString($_POST, 'id');
        $id = ctype_digit($idInput) ? (int) $idInput : 0;
        if ($action === 'eliminar') {
            $statement = $db->prepare('DELETE FROM manuales WHERE id = ? AND area = ?');
            $statement->execute([$id, $selectedArea]);
            if ($statement->rowCount() !== 1) {
                http_response_code(404);
                exit('Manual no encontrado.');
            }
            $_SESSION['manuales_notice'] = 'Manual eliminado correctamente.';
            header('Location: administrar-manuales.php?area=' . rawurlencode($selectedArea), true, 303);
            exit;
        }
        if ($action === 'editar') {
            $statement = $db->prepare('SELECT id, titulo, descripcion FROM manuales WHERE id = ? AND area = ?');
            $statement->execute([$id, $selectedArea]);
            $editing = $statement->fetch();
            if (!$editing) {
                http_response_code(404);
                exit('Manual no encontrado.');
            }
        }
        $values = [
            'titulo' => manualString($_POST, 'titulo'),
            'descripcion' => manualString($_POST, 'descripcion'),
        ];
        $upload = $_FILES['archivo'] ?? null;
        $uploadError = is_array($upload) && is_int($upload['error'] ?? null) ? $upload['error'] : UPLOAD_ERR_NO_FILE;
        $file = null;
        if ($values['titulo'] === '' || strlen($values['titulo']) > 200 || strlen($values['descripcion']) > 1000) {
            $error = 'Revisa el título y la descripción.';
        } elseif ($uploadError === UPLOAD_ERR_NO_FILE && $action === 'crear') {
            $error = 'Selecciona un archivo PDF.';
        } elseif ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
            $error = 'El servidor rechazó el PDF por su tamaño. Para admitir archivos de hasta 50 MB, configura upload_max_filesize = 50M y post_max_size = 64M en PHP y reinicia el servicio.';
        } elseif ($uploadError !== UPLOAD_ERR_NO_FILE && $uploadError !== UPLOAD_ERR_OK) {
            $error = 'El servidor no pudo recibir el PDF (error de carga ' . $uploadError . '). Revisa el espacio temporal y los permisos de escritura.';
        } elseif ($uploadError === UPLOAD_ERR_OK) {
            $tmp = is_string($upload['tmp_name'] ?? null) ? $upload['tmp_name'] : '';
            $name = is_string($upload['name'] ?? null) ? $upload['name'] : '';
            $size = is_int($upload['size'] ?? null) ? $upload['size'] : 0;
            if (!is_uploaded_file($tmp) || $size < 1 || $size > 50 * 1024 * 1024
                || strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'pdf'
                || (new finfo(FILEINFO_MIME_TYPE))->file($tmp) !== 'application/pdf'
            ) {
                $error = 'Selecciona un PDF válido de hasta 50 MB.';
            } else {
                $file = file_get_contents($tmp);
                if ($file === false) {
                    throw new RuntimeException('No se pudo leer el archivo temporal.');
                }
            }
        }
        if ($error === '') {
            if ($action === 'crear') {
                $statement = $db->prepare('INSERT INTO manuales (titulo, descripcion, area, archivo) VALUES (?, ?, ?, ?)');
                $statement->execute([$values['titulo'], $values['descripcion'], $selectedArea, $file]);
            } else {
                if ($file !== null) {
                    $statement = $db->prepare('UPDATE manuales SET titulo = ?, descripcion = ?, archivo = ? WHERE id = ? AND area = ?');
                    $statement->execute([$values['titulo'], $values['descripcion'], $file, $id, $selectedArea]);
                } else {
                    $statement = $db->prepare('UPDATE manuales SET titulo = ?, descripcion = ? WHERE id = ? AND area = ?');
                    $statement->execute([$values['titulo'], $values['descripcion'], $id, $selectedArea]);
                }
                if ($statement->rowCount() === 0) {
                    $statement = $db->prepare('SELECT id FROM manuales WHERE id = ? AND area = ?');
                    $statement->execute([$id, $selectedArea]);
                    if (!$statement->fetch()) {
                        http_response_code(409);
                        exit('El manual ya no está disponible. Vuelve a cargar la página.');
                    }
                }
            }
            $_SESSION['manuales_notice'] = 'Manual guardado correctamente.';
            header('Location: administrar-manuales.php?area=' . rawurlencode($selectedArea), true, 303);
            exit;
        }
    } elseif (isset($_GET['editar'])) {
        if (!$canEdit || $selectedArea === '') {
            http_response_code(403);
            exit('Acceso denegado.');
        }
        $idInput = manualString($_GET, 'editar');
        $statement = $db->prepare('SELECT id, titulo, descripcion FROM manuales WHERE id = ? AND area = ?');
        $statement->execute([ctype_digit($idInput) ? (int) $idInput : 0, $selectedArea]);
        $editing = $statement->fetch();
        if (!$editing) {
            http_response_code(404);
            exit('Manual no encontrado.');
        }
        $values = ['titulo' => $editing['titulo'], 'descripcion' => $editing['descripcion']];
    }
    if (!$isManagement && isset($_GET['ver'])) {
        $idInput = manualString($_GET, 'ver');
        $statement = $db->prepare('SELECT id, titulo, descripcion, archivo FROM manuales WHERE id = ? AND area = ?');
        $statement->execute([ctype_digit($idInput) ? (int) $idInput : 0, $selectedArea]);
        $viewing = $statement->fetch();
        if (!$viewing || $selectedArea === '') {
            http_response_code(404);
            exit('Manual no encontrado.');
        }
        $pageCount = paginasManual($viewing['archivo']);
        unset($viewing['archivo']);
        $manuals = [];
    } else {
        $statement = $db->prepare('SELECT id, titulo, descripcion FROM manuales WHERE area = ? ORDER BY titulo, id');
        $statement->execute([$selectedArea]);
        $manuals = $statement->fetchAll();
    }
} catch (PDOException | RuntimeException $exception) {
    error_log('Smart Business manuales: ' . $exception->getMessage());
    http_response_code(503);
    exit('No fue posible administrar los manuales. Contacta al administrador.');
}

$pageTitle = $viewing ? $viewing['titulo'] : ($isManagement ? 'Administrar manuales' : 'Procedimientos y Manuales');
portalStart($pageTitle);
?>
<div class="clients-header">
    <?php portalBrand(); ?>
    <div><h1><?= e($pageTitle) ?></h1><p><?= $viewing ? e($viewing['descripcion']) : ($isManagement ? 'Administra los manuales en PDF según tus permisos.' : 'Consulta los documentos en PDF disponibles para las áreas autorizadas.') ?></p></div>
</div>
<?php if ($notice !== ''): ?><p class="notice" role="status"><?= e($notice) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($viewing): ?>
    <?php $manualUrl = 'manuales.php?area=' . rawurlencode($selectedArea); ?>
    <div class="manuals-view-actions">
        <a href="<?= e($manualUrl) ?>">← Volver a procedimientos</a>
        <?php if ($canDownload): ?><a href="<?= e($manualUrl . '&descargar=' . (int) $viewing['id']) ?>">Descargar PDF</a><?php endif; ?>
    </div>
    <div class="manuals-viewer" aria-label="<?= e('Páginas de ' . $viewing['titulo']) ?>">
        <?php for ($page = 1; $page <= $pageCount; $page++): ?>
            <img src="<?= e($manualUrl . '&documento=' . (int) $viewing['id'] . '&pagina=' . $page) ?>"
                alt="<?= e('Página ' . $page . ' de ' . $pageCount . ' del documento') ?>" width="850" height="1100" draggable="false" loading="lazy">
        <?php endfor; ?>
    </div>
<?php elseif ($selectedArea === ''): ?>
    <p class="notice">No tienes un área asignada. Solicítala al administrador para consultar manuales.</p>
<?php else: ?>
<?php if ($isManagement || count($availableAreas) > 1): ?>
<section class="card clients-card manuals-card">
    <form method="get" class="permissions-role-form">
        <label>Áreas
            <select name="area">
                <?php foreach ($availableAreas as $key => $label): ?>
                    <option value="<?= e($key) ?>" <?= $selectedArea === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="submit">Mostrar manuales</button>
    </form>
</section>
<?php endif; ?>
<?php if ($isManagement && ($editing || $canCreate)): ?>
<section class="card clients-card manuals-card">
    <h2><?= $editing ? 'Editar manual' : 'Subir manual' ?></h2>
    <form method="post" enctype="multipart/form-data" class="manuals-form">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="accion" value="<?= $editing ? 'editar' : 'crear' ?>">
        <input type="hidden" name="area" value="<?= e($selectedArea) ?>">
        <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>
        <label>Título del manual<input name="titulo" maxlength="200" required value="<?= e($values['titulo']) ?>"></label>
        <label>Descripción<input name="descripcion" maxlength="1000" value="<?= e($values['descripcion']) ?>"></label>
        <label>Archivo PDF<input type="file" name="archivo" accept=".pdf,application/pdf" <?= $editing ? '' : 'required' ?>></label>
        <p class="muted">Máximo 50 MB. <?= $editing ? 'Deja el archivo vacío para conservar el actual.' : '' ?></p>
        <div class="clients-form-actions">
            <button type="submit"><?= $editing ? 'Guardar cambios' : 'Subir manual' ?></button>
            <?php if ($editing): ?><a class="button button-secondary" href="administrar-manuales.php?area=<?= e(rawurlencode($selectedArea)) ?>">Cancelar edición</a><?php endif; ?>
        </div>
    </form>
</section>
<?php endif; ?>
<section class="card clients-card">
    <h2>Manuales de <?= e($areas[$selectedArea]) ?></h2>
    <?php if (!$manuals): ?><p class="muted">No hay manuales en esta área.</p>
    <?php else: ?>
    <div class="table-wrap"><table class="clients-table">
        <thead><tr><th scope="col">Título</th><th scope="col">Descripción</th><th scope="col">Acciones</th></tr></thead>
        <tbody>
        <?php foreach ($manuals as $manual): ?>
            <tr>
                <td data-label="Título"><?= e($manual['titulo']) ?></td>
                <td data-label="Descripción"><?= e($manual['descripcion']) ?></td>
                <td data-label="Acciones"><div class="actions manual-row-actions">
                    <a class="icon-action icon-action-view"
                        href="manuales.php?area=<?= e(rawurlencode($selectedArea)) ?>&amp;ver=<?= (int) $manual['id'] ?>"
                        title="Ver PDF / View PDF" aria-label="Ver PDF / View PDF">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"></path>
                            <circle cx="12" cy="12" r="2.8"></circle>
                        </svg>
                    </a>
                    <?php if ($canDownload): ?>
                    <a class="icon-action icon-action-download"
                        href="manuales.php?area=<?= e(rawurlencode($selectedArea)) ?>&amp;descargar=<?= (int) $manual['id'] ?>"
                        title="Descargar PDF / Download PDF" aria-label="Descargar PDF / Download PDF">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M12 3v11m-4-4 4 4 4-4M5 16v4h14v-4"></path>
                        </svg>
                    </a>
                    <?php endif; ?>
                    <?php if ($isManagement && $canEdit): ?>
                    <a class="icon-action icon-action-view"
                        href="administrar-manuales.php?area=<?= e(rawurlencode($selectedArea)) ?>&amp;editar=<?= (int) $manual['id'] ?>"
                        title="Editar / Edit" aria-label="Editar manual / Edit manual">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="m14 5 5 5M4 20l4.5-1 10-10a2.1 2.1 0 0 0-3-3l-10 10L4 20Z"></path>
                            <path d="m13.5 7.5 3 3"></path>
                        </svg>
                    </a>
                    <?php endif; ?>
                    <?php if ($isManagement && $canDelete): ?>
                    <form method="post" class="inline">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="accion" value="eliminar">
                        <input type="hidden" name="area" value="<?= e($selectedArea) ?>">
                        <input type="hidden" name="id" value="<?= (int) $manual['id'] ?>">
                        <button class="icon-action icon-action-delete" type="submit"
                            title="Eliminar / Delete" aria-label="Eliminar manual / Delete manual"
                            onclick="return confirm('¿Eliminar este manual? / Delete this manual?')">
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M4 7h16M9 7V4h6v3m3 0-1 13H7L6 7m4 4v5m4-5v5"></path>
                            </svg>
                        </button>
                    </form>
                    <?php endif; ?>
                </div></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php portalEnd(); ?>
