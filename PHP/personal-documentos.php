<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/personal-archivos.php';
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
$notice = $_SESSION['personal_documentos_notice'] ?? '';
unset($_SESSION['personal_documentos_notice']);

function datosControlDocumento(): array
{
    $class = $_POST['clase_documento'] ?? '';
    $expiry = $_POST['vencimiento'] ?? '';
    if (!is_string($class) || !is_string($expiry)) {
        throw new InvalidArgumentException('Revisa el tipo y el vencimiento del documento.');
    }
    $class = trim($class);
    if (mb_strlen($class, 'UTF-8') > 150 || preg_match('/[\x00-\x1f\x7f]/', $class)) {
        throw new InvalidArgumentException('El tipo de documento no es válido.');
    }
    if ($expiry !== '') {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $expiry);
        if (!$date || $date->format('Y-m-d') !== $expiry) {
            throw new InvalidArgumentException('Revisa la fecha de vencimiento del documento.');
        }
    }
    return [$class, $expiry === '' ? null : $expiry];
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
        header('Content-Disposition: attachment; filename="documento.' . $extensions[$document['tipo']] . '"');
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
        if ($action === 'subir') {
            if (!puede('Recursos Humanos', 'crear')) {
                http_response_code(403);
                exit('Acceso denegado.');
            }
            $file = $_FILES['documento'] ?? [];
            $name = is_string($file['name'] ?? null) ? basename(str_replace('\\', '/', $file['name'])) : '';
            if ($name === '' || mb_strlen($name, 'UTF-8') > 255 || preg_match('/[\x00-\x1f\x7f]/', $name)) {
                throw new InvalidArgumentException('El nombre del archivo no es válido.');
            }
            [$class, $expiry] = datosControlDocumento();
            $uploaded = personalArchivo($file, 50 * 1024 * 1024, true);
            $statement = $db->prepare('INSERT INTO personal_documentos (personal_id, nombre, tipo, clase_documento, vencimiento, contenido) SELECT id, ?, ?, ?, ?, ? FROM personal WHERE id = ? AND archivado = 0');
            $statement->execute([$name, $uploaded['tipo'], $class, $expiry, $uploaded['contenido'], $id]);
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
            [$class, $expiry] = datosControlDocumento();
            $statement = $db->prepare('UPDATE personal_documentos d JOIN personal p ON p.id = d.personal_id SET d.clase_documento = ?, d.vencimiento = ? WHERE d.id = ? AND p.id = ? AND p.archivado = 0');
            $statement->execute([$class, $expiry, (int) $documentId, $id]);
            if ($statement->rowCount() === 0) {
                $statement = $db->prepare('SELECT COUNT(*) FROM personal_documentos d JOIN personal p ON p.id = d.personal_id WHERE d.id = ? AND p.id = ? AND p.archivado = 0 AND d.clase_documento = ? AND d.vencimiento <=> ?');
                $statement->execute([(int) $documentId, $id, $class, $expiry]);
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
    $statement = $db->prepare('SELECT id, nombre, tipo, clase_documento, vencimiento, creado_en FROM personal_documentos WHERE personal_id = ? ORDER BY creado_en DESC, id DESC');
    $statement->execute([$id]);
    $documents = $statement->fetchAll();
} catch (InvalidArgumentException $exception) {
    $error = $exception->getMessage();
    try {
        $statement = $db->prepare('SELECT id, nombre, tipo, clase_documento, vencimiento, creado_en FROM personal_documentos WHERE personal_id = ? ORDER BY creado_en DESC, id DESC');
        $statement->execute([$id]);
        $documents = $statement->fetchAll();
    } catch (PDOException $queryException) {
        error_log('Smart Business documentos de personal: ' . $queryException->getMessage());
        http_response_code(503);
        exit('No fue posible consultar los documentos. Contacta al administrador.');
    }
} catch (PDOException | RuntimeException $exception) {
    error_log('Smart Business documentos de personal: ' . $exception->getMessage());
    http_response_code(503);
    exit('No fue posible procesar los documentos. Contacta al administrador.');
}

portalStart('Documentos del personal');
?>
<div class="clients-header"><?php portalBrand(); ?><div><h1>Documentos del personal</h1><p><?= e(trim($person['apellido_paterno'] . ' ' . $person['apellido_materno'] . ' ' . $person['nombres'])) ?></p></div></div>
<?php if ($notice !== ''): ?><p class="notice" role="status"><?= e($notice) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
<p><a class="button" href="personal.php?id=<?= $id ?>&amp;modo=ver">Volver a la ficha</a></p>
<?php if (puede('Recursos Humanos', 'crear') && !(int) $person['archivado']): ?>
<section class="card personal-card">
    <h2>Agregar documento</h2>
    <form method="post" enctype="multipart/form-data" class="personal-search">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="accion" value="subir">
        <label><span>PDF, JPG o PNG (máximo 50 MB)</span><input type="file" name="documento" accept="application/pdf,image/jpeg,image/png" required></label>
        <label><span>Tipo de documento (opcional)</span><input name="clase_documento" maxlength="150"></label>
        <label><span>Vencimiento (opcional)</span><input type="date" name="vencimiento"></label>
        <button type="submit">Subir documento</button>
    </form>
</section>
<?php endif; ?>
<section class="card personal-card"><h2>Documentos registrados</h2><div class="table-wrap">
<table class="users-table"><thead><tr><th>Nombre</th><th>Tipo</th><th>Vencimiento</th><th>Fecha de carga</th><th>Acciones</th></tr></thead><tbody>
<?php foreach ($documents as $document): ?>
    <tr><td data-label="Nombre"><?= e($document['nombre']) ?></td><td data-label="Tipo"><?= e($document['clase_documento'] !== '' ? $document['clase_documento'] : 'Sin tipo') ?></td><td data-label="Vencimiento"><?= e($document['vencimiento'] ?? 'Pendiente') ?></td><td data-label="Fecha de carga"><?= e($document['creado_en']) ?></td><td data-label="Acciones"><div class="actions">
        <a class="button" href="personal-documentos.php?id=<?= $id ?>&amp;documento=<?= (int) $document['id'] ?>">Descargar</a>
        <?php if (puede('Recursos Humanos', 'eliminar') && !(int) $person['archivado']): ?>
        <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="documento_id" value="<?= (int) $document['id'] ?>"><button type="submit">Eliminar documento</button></form>
        <?php endif; ?>
    </div>
    <?php if (puede('Recursos Humanos', 'editar') && !(int) $person['archivado']): ?>
        <details class="personal-document-edit"><summary>Editar tipo y vencimiento</summary>
            <form method="post" class="personal-search">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="accion" value="editar_datos"><input type="hidden" name="documento_id" value="<?= (int) $document['id'] ?>">
                <label><span>Tipo de documento</span><input name="clase_documento" maxlength="150" value="<?= e($document['clase_documento']) ?>"></label>
                <label><span>Vencimiento</span><input type="date" name="vencimiento" value="<?= e($document['vencimiento'] ?? '') ?>"></label>
                <button type="submit">Guardar</button>
            </form>
        </details>
    <?php endif; ?>
    </td></tr>
<?php endforeach; ?>
<?php if (!$documents): ?><tr><td colspan="5">No hay documentos registrados.</td></tr><?php endif; ?>
</tbody></table></div></section>
<?php portalEnd(); ?>
