<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/personal-archivos.php';
require __DIR__ . '/personal-checklist.php';
$downloadOnly = $_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['documento']) && !isset($_GET['foto']);
if (!puede('Recursos Humanos', 'ver') && !($downloadOnly && puede('Control de documentos', 'ver'))) {
    http_response_code(403);
    exit('Acceso denegado.');
}
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

$idValue = $_GET['id'] ?? $_POST['id'] ?? '';
$id = is_string($idValue) && ctype_digit($idValue) ? (int) $idValue : 0;
if ($id < 1) {
    http_response_code(400);
    exit('Ficha no válida.');
}
$error = '';
$submittedChecklist = null;
$notice = $_SESSION['personal_documentos_notice'] ?? '';
unset($_SESSION['personal_documentos_notice']);

function datosControlDocumento(): array
{
    $class = $_POST['clase_documento'] ?? '';
    $expiry = $_POST['vencimiento'] ?? '';
    $neverExpires = $_POST['no_vence'] ?? '0';
    if (!is_string($class) || !is_string($expiry) || !is_string($neverExpires) || !in_array($neverExpires, ['0', '1'], true)) {
        throw new InvalidArgumentException('Revisa el tipo y el vencimiento del documento.');
    }
    $class = trim($class);
    if (mb_strlen($class, 'UTF-8') > 150 || preg_match('/[\x00-\x1f\x7f]/', $class)) {
        throw new InvalidArgumentException('El tipo de documento no es válido.');
    }
    if ($neverExpires === '1' && $expiry !== '') {
        throw new InvalidArgumentException('Un documento que no vence no puede tener fecha de vencimiento.');
    }
    if ($expiry !== '') {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $expiry);
        if (!$date || $date->format('Y-m-d') !== $expiry) {
            throw new InvalidArgumentException('Revisa la fecha de vencimiento del documento.');
        }
    }
    return [$class, $expiry === '' ? null : $expiry, (int) $neverExpires];
}

try {
    $statement = $db->prepare('SELECT id, apellido_paterno, apellido_materno, nombres, archivado FROM personal WHERE id = ?');
    $statement->execute([$id]);
    $person = $statement->fetch();
    if (!$person) {
        http_response_code(404);
        exit('Ficha no encontrada.');
    }

    if (isset($_GET['foto'])) {
        $statement = $db->prepare('SELECT foto, foto_tipo FROM personal WHERE id = ? AND foto IS NOT NULL');
        $statement->execute([$id]);
        $photo = $statement->fetch();
        if (!$photo || !in_array($photo['foto_tipo'], ['image/jpeg', 'image/png'], true)) {
            http_response_code(404);
            exit('Foto no encontrada.');
        }
        header('Content-Type: ' . $photo['foto_tipo']);
        echo $photo['foto'];
        exit;
    }

    if (isset($_GET['documento'])) {
        $preview = $_GET['vista'] ?? '';
        if (!is_string($preview) || !in_array($preview, ['', '1'], true)) {
            http_response_code(400);
            exit('Vista de documento no válida.');
        }
        $documentId = $_GET['documento'];
        if (!is_string($documentId) || !ctype_digit($documentId) || (int) $documentId < 1) {
            http_response_code(400);
            exit('Documento no válido.');
        }
        $statement = $db->prepare('SELECT tipo, contenido FROM personal_documentos WHERE id = ? AND personal_id = ?');
        $statement->execute([(int) $documentId, $id]);
        $document = $statement->fetch();
        $extensions = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
        if (!$document || !isset($extensions[$document['tipo']])) {
            http_response_code(404);
            exit('Documento no encontrado.');
        }
        header('Content-Type: ' . $document['tipo']);
        header('Content-Disposition: ' . ($preview === '1' ? 'inline' : 'attachment') . '; filename="documento.' . $extensions[$document['tipo']] . '"');
        if ($preview === '1') {
            header("Content-Security-Policy: sandbox; default-src 'none'; frame-ancestors 'none'");
            header('X-Frame-Options: DENY');
        }
        echo $document['contenido'];
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && $_POST === [] && $_FILES === []) {
            http_response_code(413);
            exit('La carga supera el límite configurado en el servidor.');
        }
        if (!validCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            exit('La sesión del formulario ha caducado. Vuelve a cargar la página.');
        }
        if ((int) $person['archivado'] === 1) {
            http_response_code(403);
            exit('No se pueden modificar documentos de una ficha archivada.');
        }
        $action = is_string($_POST['accion'] ?? null) ? $_POST['accion'] : '';
        if ($action === 'guardar_checklist') {
            if (!puede('Recursos Humanos', 'editar')) {
                http_response_code(403);
                exit('Acceso denegado.');
            }
            $received = $_POST['recibido'] ?? [];
            $expiries = $_POST['fecha_checklist'] ?? [];
            if (!is_array($received) || !is_array($expiries)
                || array_diff_key($received, $documentChecklist) || array_diff_key($expiries, $documentChecklist)
                || ($_POST['checklist_completo'] ?? '') !== '1') {
                throw new InvalidArgumentException('La lista de documentos está incompleta o contiene datos no válidos.');
            }
            $validatedChecklist = [];
            foreach ($documentChecklist as $key => $definition) {
                $checked = $received[$key] ?? '';
                $expiry = $expiries[$key] ?? '';
                if (!$definition[2] && !array_key_exists($key, $expiries)) {
                    throw new InvalidArgumentException('La lista de documentos está incompleta. Vuelve a cargar la página.');
                }
                if (!is_string($checked) || !in_array($checked, ['', '1'], true) || !is_string($expiry)) {
                    throw new InvalidArgumentException('Revisa los datos de «' . $definition[0] . '».');
                }
                if ($expiry !== '') {
                    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $expiry);
                    if ($definition[2] || !$date || $date->format('Y-m-d') !== $expiry) {
                        throw new InvalidArgumentException('Revisa el vencimiento de «' . $definition[0] . '».');
                    }
                }
                $validatedChecklist[$key] = ['recibido' => $checked === '1', 'vencimiento' => $expiry];
            }
            $submittedChecklist = $validatedChecklist;
            $db->beginTransaction();
            $statement = $db->prepare('SELECT id FROM personal WHERE id = ? AND archivado = 0 FOR UPDATE');
            $statement->execute([$id]);
            if (!$statement->fetch()) {
                throw new InvalidArgumentException('La ficha no existe o está archivada.');
            }
            $statement = $db->prepare(
                'INSERT INTO personal_documentos_checklist (personal_id, documento, recibido, vencimiento) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE recibido = VALUES(recibido), vencimiento = VALUES(vencimiento)'
            );
            foreach ($submittedChecklist as $key => $item) {
                $statement->execute([$id, $key, $item['recibido'] ? 1 : 0, $item['vencimiento'] === '' ? null : $item['vencimiento']]);
            }
            $db->commit();
        } elseif ($action === 'subir') {
            if (!puede('Recursos Humanos', 'crear')) {
                http_response_code(403);
                exit('Acceso denegado.');
            }
            $file = $_FILES['documento'] ?? [];
            $name = is_string($file['name'] ?? null) ? basename(str_replace('\\', '/', $file['name'])) : '';
            if ($name === '' || mb_strlen($name, 'UTF-8') > 255 || preg_match('/[\x00-\x1f\x7f]/', $name)) {
                throw new InvalidArgumentException('El nombre del archivo no es válido.');
            }
            [$class, $expiry, $neverExpires] = datosControlDocumento();
            $uploaded = personalArchivo($file, 50 * 1024 * 1024, true);
            $statement = $db->prepare('INSERT INTO personal_documentos (personal_id, nombre, tipo, clase_documento, vencimiento, no_vence, contenido) SELECT id, ?, ?, ?, ?, ?, ? FROM personal WHERE id = ? AND archivado = 0');
            $statement->execute([$name, $uploaded['tipo'], $class, $expiry, $neverExpires, $uploaded['contenido'], $id]);
            if ($statement->rowCount() !== 1) {
                throw new InvalidArgumentException('La ficha no existe o está archivada.');
            }
        } elseif ($action === 'editar_datos') {
            if (!puede('Recursos Humanos', 'editar')) {
                http_response_code(403);
                exit('Acceso denegado.');
            }
            $documentId = $_POST['documento_id'] ?? '';
            if (!is_string($documentId) || !ctype_digit($documentId) || (int) $documentId < 1) {
                throw new InvalidArgumentException('Documento no válido.');
            }
            [$class, $expiry, $neverExpires] = datosControlDocumento();
            $statement = $db->prepare('UPDATE personal_documentos d JOIN personal p ON p.id = d.personal_id SET d.clase_documento = ?, d.vencimiento = ?, d.no_vence = ? WHERE d.id = ? AND p.id = ? AND p.archivado = 0');
            $statement->execute([$class, $expiry, $neverExpires, (int) $documentId, $id]);
            if ($statement->rowCount() === 0) {
                $statement = $db->prepare('SELECT COUNT(*) FROM personal_documentos d JOIN personal p ON p.id = d.personal_id WHERE d.id = ? AND p.id = ? AND p.archivado = 0 AND d.clase_documento = ? AND d.vencimiento <=> ? AND d.no_vence = ?');
                $statement->execute([(int) $documentId, $id, $class, $expiry, $neverExpires]);
                if ((int) $statement->fetchColumn() !== 1) {
                    throw new InvalidArgumentException('El documento no existe o la ficha está archivada.');
                }
            }
        } elseif ($action === 'eliminar') {
            if (!puede('Recursos Humanos', 'eliminar')) {
                http_response_code(403);
                exit('Acceso denegado.');
            }
            $documentId = $_POST['documento_id'] ?? '';
            if (!is_string($documentId) || !ctype_digit($documentId) || (int) $documentId < 1) {
                throw new InvalidArgumentException('Documento no válido.');
            }
            $statement = $db->prepare('DELETE d FROM personal_documentos d JOIN personal p ON p.id = d.personal_id WHERE d.id = ? AND p.id = ? AND p.archivado = 0');
            $statement->execute([(int) $documentId, $id]);
            if ($statement->rowCount() !== 1) {
                throw new InvalidArgumentException('El documento no existe.');
            }
        } else {
            http_response_code(400);
            exit('Acción no válida.');
        }
        $_SESSION['personal_documentos_notice'] = 'Documentos actualizados correctamente.';
        header('Location: personal-documentos.php?id=' . $id, true, 303);
        exit;
    }
    $statement = $db->prepare('SELECT id, nombre, tipo, clase_documento, vencimiento, no_vence, creado_en FROM personal_documentos WHERE personal_id = ? ORDER BY creado_en DESC, id DESC');
    $statement->execute([$id]);
    $documents = $statement->fetchAll();
} catch (InvalidArgumentException $exception) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    $error = $exception->getMessage();
    if (($action ?? '') === 'guardar_checklist') {
        $error .= ' No se guardaron los cambios de la lista.';
    }
    try {
        $statement = $db->prepare('SELECT id, nombre, tipo, clase_documento, vencimiento, no_vence, creado_en FROM personal_documentos WHERE personal_id = ? ORDER BY creado_en DESC, id DESC');
        $statement->execute([$id]);
        $documents = $statement->fetchAll();
    } catch (PDOException $queryException) {
        error_log('Smart Business documentos de personal: ' . $queryException->getMessage());
        http_response_code(503);
        exit('No fue posible consultar los documentos. Contacta al administrador.');
    }
} catch (PDOException | RuntimeException $exception) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('Smart Business documentos de personal: ' . $exception->getMessage());
    http_response_code(503);
    exit('No fue posible procesar los documentos. Contacta al administrador.');
}

try {
    $statement = $db->prepare('SELECT documento, recibido, vencimiento FROM personal_documentos_checklist WHERE personal_id = ?');
    $statement->execute([$id]);
    $checklistRows = [];
    foreach ($statement->fetchAll() as $row) {
        $checklistRows[$row['documento']] = $row;
    }
} catch (PDOException $exception) {
    error_log('Smart Business lista de documentos: ' . $exception->getMessage());
    http_response_code(503);
    exit('No fue posible consultar la lista de documentos. Contacta al administrador.');
}

portalStart('Documentos del personal');
?>
<div class="clients-header"><?php portalBrand(); ?><div><h1>Documentos del personal</h1><p><?= e(trim($person['apellido_paterno'] . ' ' . $person['apellido_materno'] . ' ' . $person['nombres'])) ?></p></div></div>
<?php if ($notice !== ''): ?><p class="notice" role="status"><?= e($notice) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
<p><a class="button" href="personal.php?id=<?= $id ?>&amp;modo=ver">Volver a la ficha</a></p>
<section class="card personal-card">
    <h2>Lista de documentos</h2>
    <p class="muted">Marca manualmente los documentos recibidos. Las casillas comienzan sin marcar, aunque ya existan archivos. Las fechas se ingresan manualmente y son independientes de los archivos adjuntos. Si desmarcas un documento, su fecha se conserva.</p>
    <?php $canEditChecklist = puede('Recursos Humanos', 'editar') && !(int) $person['archivado']; ?>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="accion" value="guardar_checklist">
        <div class="table-wrap"><table class="users-table">
            <thead><tr><th>Documento</th><th>Recibido</th><th>Vigencia de referencia</th><th>Vencimiento</th><th>Estado</th></tr></thead>
            <tbody>
            <?php foreach ($documentChecklist as $key => $definition):
                $entry = $submittedChecklist[$key] ?? $checklistRows[$key] ?? [];
                $received = (bool) ($entry['recibido'] ?? false);
                $expiry = (string) ($entry['vencimiento'] ?? '');
                [$status, $statusLabel] = estadoDocumentoChecklist($received, $definition[2], $expiry, new DateTimeImmutable('today'));
            ?>
                <tr>
                    <td data-label="Documento"><?= e($definition[0]) ?></td>
                    <td data-label="Recibido"><label><input type="checkbox" name="recibido[<?= e($key) ?>]" value="1" <?= $received ? 'checked' : '' ?> <?= $canEditChecklist ? '' : 'disabled' ?>> <span class="sr-only"><?= e('Recibido: ' . $definition[0]) ?></span></label></td>
                    <td data-label="Vigencia de referencia"><?= e($definition[1]) ?></td>
                    <td data-label="Vencimiento">
                        <?php if ($definition[2]): ?>No vence<?php else: ?>
                        <label><span class="sr-only"><?= e('Vencimiento: ' . $definition[0]) ?></span><input type="date" name="fecha_checklist[<?= e($key) ?>]" value="<?= e($expiry) ?>" <?= $canEditChecklist ? '' : 'disabled' ?>></label>
                        <?php endif; ?>
                    </td>
                    <td data-label="Estado"><?= e($statusLabel) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php if ($canEditChecklist): ?><input type="hidden" name="checklist_completo" value="1"><button type="submit">Guardar lista</button><?php endif; ?>
    </form>
</section>
<?php if (puede('Recursos Humanos', 'crear') && !(int) $person['archivado']): ?>
<section class="card personal-card">
    <h2>Agregar documento</h2>
    <form method="post" enctype="multipart/form-data" class="personal-search document-expiry-form">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="accion" value="subir">
        <label><span>PDF, JPG o PNG (máximo 50 MB)</span><input type="file" name="documento" accept="application/pdf,image/jpeg,image/png" required></label>
        <label><span>Tipo de documento (opcional)</span><input name="clase_documento" maxlength="150"></label>
        <label><span>Vencimiento (opcional)</span><input type="date" name="vencimiento"></label>
        <label><span>Vigencia</span><select name="no_vence"><option value="0">Con fecha o pendiente</option><option value="1">No vence</option></select></label>
        <button type="submit">Subir documento</button>
    </form>
</section>
<?php endif; ?>
<section class="card personal-card"><h2>Documentos registrados</h2><div class="table-wrap">
<table class="users-table"><thead><tr><th>Nombre</th><th>Tipo</th><th>Vencimiento</th><th>Fecha de carga</th><th>Acciones</th></tr></thead><tbody>
<?php foreach ($documents as $document): ?>
    <tr><td data-label="Nombre"><?= e($document['nombre']) ?></td><td data-label="Tipo"><?= e($document['clase_documento'] !== '' ? $document['clase_documento'] : 'Sin tipo') ?></td><td data-label="Vencimiento"><?= e((int) $document['no_vence'] === 1 ? 'No vence' : ($document['vencimiento'] ?? 'Pendiente')) ?></td><td data-label="Fecha de carga"><?= e($document['creado_en']) ?></td><td data-label="Acciones"><div class="actions">
        <a class="button document-preview" href="personal-documentos.php?id=<?= $id ?>&amp;documento=<?= (int) $document['id'] ?>&amp;vista=1" target="_blank" rel="noopener noreferrer" aria-label="<?= e('Visualizar ' . $document['nombre'] . ' en una pestaña nueva') ?>" title="Visualizar en una pestaña nueva">
            <svg class="document-preview-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"></path><circle cx="12" cy="12" r="3"></circle></svg>
            Visualizar
        </a>
        <a class="button" href="personal-documentos.php?id=<?= $id ?>&amp;documento=<?= (int) $document['id'] ?>">Descargar</a>
        <?php if (puede('Recursos Humanos', 'eliminar') && !(int) $person['archivado']): ?>
        <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="documento_id" value="<?= (int) $document['id'] ?>"><button type="submit">Eliminar documento</button></form>
        <?php endif; ?>
    </div>
    <?php if (puede('Recursos Humanos', 'editar') && !(int) $person['archivado']): ?>
        <details class="personal-document-edit"><summary>Editar tipo y vencimiento</summary>
            <form method="post" class="personal-search document-expiry-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="accion" value="editar_datos"><input type="hidden" name="documento_id" value="<?= (int) $document['id'] ?>">
                <label><span>Tipo de documento</span><input name="clase_documento" maxlength="150" value="<?= e($document['clase_documento']) ?>"></label>
                <label><span>Vencimiento</span><input type="date" name="vencimiento" value="<?= e($document['vencimiento'] ?? '') ?>"></label>
                <label><span>Vigencia</span><select name="no_vence"><option value="0">Con fecha o pendiente</option><option value="1" <?= (int) $document['no_vence'] === 1 ? 'selected' : '' ?>>No vence</option></select></label>
                <button type="submit">Guardar</button>
            </form>
        </details>
    <?php endif; ?>
    </td></tr>
<?php endforeach; ?>
<?php if (!$documents): ?><tr><td colspan="5">No hay documentos registrados.</td></tr><?php endif; ?>
</tbody></table></div></section>
<script src="../Desarrollos_JS/personal-documentos.js?v=<?= filemtime(dirname(__DIR__) . '/Desarrollos_JS/personal-documentos.js') ?>" defer></script>
<?php portalEnd(); ?>
