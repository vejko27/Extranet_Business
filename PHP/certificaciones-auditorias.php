<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';

exigirPermiso('Certificaciones y Auditorías', 'ver');

$canUpload = puede('Certificaciones y Auditorías', 'crear');
$canDelete = puede('Certificaciones y Auditorías', 'eliminar');
$notice = $_SESSION['certificaciones_notice'] ?? '';
unset($_SESSION['certificaciones_notice']);
$error = '';
$values = [
    'titulo' => '',
    'tipo' => 'certificacion',
    'entidad' => '',
    'fecha_documento' => '',
    'fecha_vencimiento' => '',
    'descripcion' => '',
];

function certificacionTexto(array $input, string $key): string
{
    return is_string($input[$key] ?? null) ? trim($input[$key]) : '';
}

try {
    if (isset($_GET['archivo'])) {
        $idInput = $_GET['archivo'];
        if (!is_string($idInput) || !ctype_digit($idInput) || (int) $idInput < 1) {
            http_response_code(400);
            exit('Documento no válido / Invalid document.');
        }
        $download = ($_GET['descargar'] ?? '') === '1';
        $statement = $db->prepare(
            'SELECT nombre_archivo, archivo FROM certificaciones_auditorias WHERE id = ?'
        );
        $statement->execute([(int) $idInput]);
        $document = $statement->fetch();
        if (!$document) {
            http_response_code(404);
            exit('Documento no encontrado / Document not found.');
        }
        $filename = preg_replace('/[\x00-\x1f\x7f"\\\\]/', '_', (string) $document['nombre_archivo']);
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . ($download ? 'attachment' : 'inline')
            . '; filename="' . ($filename !== '' ? $filename : 'documento.pdf') . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header('Cross-Origin-Resource-Policy: same-origin');
        if (!$download) {
            header("Content-Security-Policy: sandbox; default-src 'none'; frame-ancestors 'self'");
            header('X-Frame-Options: SAMEORIGIN');
        }
        echo $document['archivo'];
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && $_POST === [] && $_FILES === []) {
            http_response_code(413);
            exit('La carga supera el límite configurado / Upload exceeds the configured limit.');
        }
        if (!validCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            exit('La sesión del formulario ha caducado / The form session has expired.');
        }
        $action = certificacionTexto($_POST, 'accion');
        if ($action === 'eliminar') {
            if (!$canDelete) {
                http_response_code(403);
                exit('Acceso denegado / Access denied.');
            }
            $idInput = certificacionTexto($_POST, 'id');
            if (!ctype_digit($idInput) || (int) $idInput < 1) {
                throw new InvalidArgumentException('Documento no válido / Invalid document.');
            }
            $statement = $db->prepare('DELETE FROM certificaciones_auditorias WHERE id = ?');
            $statement->execute([(int) $idInput]);
            if ($statement->rowCount() !== 1) {
                http_response_code(404);
                exit('Documento no encontrado / Document not found.');
            }
            $_SESSION['certificaciones_notice'] = 'Documento eliminado correctamente / Document deleted successfully.';
        } elseif ($action === 'subir') {
            if (!$canUpload) {
                http_response_code(403);
                exit('Acceso denegado / Access denied.');
            }
            foreach (array_keys($values) as $key) {
                $values[$key] = certificacionTexto($_POST, $key);
            }
            $date = $values['fecha_documento'];
            $validDate = null;
            if ($date !== '') {
                $validDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            }
            $expiryDate = $values['fecha_vencimiento'];
            $validExpiryDate = null;
            if ($expiryDate !== '') {
                $validExpiryDate = DateTimeImmutable::createFromFormat('!Y-m-d', $expiryDate);
            }
            if ($values['titulo'] === '' || strlen($values['titulo']) > 200) {
                throw new InvalidArgumentException('Escribe un título válido / Enter a valid title.');
            }
            if (!in_array($values['tipo'], ['certificacion', 'auditoria'], true)) {
                throw new InvalidArgumentException('Selecciona un tipo válido / Select a valid type.');
            }
            if (strlen($values['entidad']) > 200 || strlen($values['descripcion']) > 1000) {
                throw new InvalidArgumentException('Revisa la entidad y la descripción / Check the entity and description.');
            }
            if ($date !== '' && (!$validDate || $validDate->format('Y-m-d') !== $date)) {
                throw new InvalidArgumentException('Selecciona una fecha de emisión válida / Select a valid issue date.');
            }
            if ($expiryDate !== '' && (!$validExpiryDate || $validExpiryDate->format('Y-m-d') !== $expiryDate)) {
                throw new InvalidArgumentException('Selecciona una fecha de vencimiento válida / Select a valid expiration date.');
            }
            if ($validDate !== null && $validExpiryDate !== null && $validExpiryDate < $validDate) {
                throw new InvalidArgumentException('La fecha de vencimiento no puede ser anterior a la fecha de emisión / The expiration date cannot be earlier than the issue date.');
            }

            $file = $_FILES['archivo'] ?? [];
            $uploadError = is_array($file) && is_int($file['error'] ?? null)
                ? $file['error'] : UPLOAD_ERR_NO_FILE;
            if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
                throw new InvalidArgumentException('El archivo supera el tamaño permitido / The file exceeds the allowed size.');
            }
            if ($uploadError !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException('No se pudo recibir el PDF / The PDF could not be received.');
            }
            $tmp = is_string($file['tmp_name'] ?? null) ? $file['tmp_name'] : '';
            $name = is_string($file['name'] ?? null)
                ? basename(str_replace('\\', '/', $file['name'])) : '';
            $size = is_int($file['size'] ?? null) ? $file['size'] : 0;
            if (!is_uploaded_file($tmp) || $size < 1 || $size > 50 * 1024 * 1024
                || strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'pdf'
                || (new finfo(FILEINFO_MIME_TYPE))->file($tmp) !== 'application/pdf'
                || $name === '' || strlen($name) > 255
            ) {
                throw new InvalidArgumentException('Selecciona un PDF válido de hasta 50 MB / Select a valid PDF up to 50 MB.');
            }
            $content = file_get_contents($tmp);
            if ($content === false) {
                throw new RuntimeException('No se pudo leer el archivo temporal.');
            }
            $statement = $db->prepare(
                'INSERT INTO certificaciones_auditorias
                    (titulo, tipo, entidad, fecha_documento, fecha_vencimiento, descripcion, nombre_archivo, archivo, usuario_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $statement->execute([
                $values['titulo'], $values['tipo'], $values['entidad'], $date === '' ? null : $date,
                $expiryDate === '' ? null : $expiryDate,
                $values['descripcion'], $name, $content, (int) $_SESSION['id_usuario'],
            ]);
            $_SESSION['certificaciones_notice'] = 'Documento cargado correctamente / Document uploaded successfully.';
        } else {
            http_response_code(400);
            exit('Acción no válida / Invalid action.');
        }
        header('Location: certificaciones-auditorias.php', true, 303);
        exit;
    }

    $documents = $db->query(
        'SELECT c.id, c.titulo, c.tipo, c.entidad, c.fecha_documento, c.fecha_vencimiento, c.descripcion,
                c.nombre_archivo, c.creado_en
         FROM certificaciones_auditorias c
         ORDER BY c.fecha_documento IS NULL, c.fecha_documento DESC, c.id DESC'
    )->fetchAll();
    $entities = $db->query(
        "SELECT DISTINCT entidad FROM certificaciones_auditorias
         WHERE entidad <> '' ORDER BY entidad"
    )->fetchAll(PDO::FETCH_COLUMN);
} catch (InvalidArgumentException $exception) {
    $error = $exception->getMessage();
    $documents = $db->query(
        'SELECT c.id, c.titulo, c.tipo, c.entidad, c.fecha_documento, c.fecha_vencimiento, c.descripcion,
                c.nombre_archivo, c.creado_en
         FROM certificaciones_auditorias c
         ORDER BY c.fecha_documento IS NULL, c.fecha_documento DESC, c.id DESC'
    )->fetchAll();
    $entities = $db->query(
        "SELECT DISTINCT entidad FROM certificaciones_auditorias
         WHERE entidad <> '' ORDER BY entidad"
    )->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException | RuntimeException $exception) {
    error_log('Smart Business certificaciones y auditorías: ' . $exception->getMessage());
    http_response_code(503);
    exit('No fue posible consultar los documentos / The documents could not be loaded.');
}

portalStart('Certificaciones y Auditorías / Certifications and Audits');
?>
<div class="clients-header">
    <?php portalBrand(); ?>
    <div>
        <h1>Certificaciones y Auditorías</h1>
        <p>Certifications and Audits</p>
    </div>
</div>
<?php if ($notice !== ''): ?><p class="notice" role="status"><?= e($notice) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>

<?php if ($canUpload): ?>
<section class="card clients-card certifications-upload">
    <h2>Subir documento / Upload document</h2>
    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="accion" value="subir">
        <div class="certifications-fields">
            <label>Título / Title<input name="titulo" maxlength="200" required value="<?= e($values['titulo']) ?>"></label>
            <label>Tipo / Type
                <select name="tipo" required>
                    <option value="certificacion"<?= $values['tipo'] === 'certificacion' ? ' selected' : '' ?>>Certificaciones</option>
                    <option value="auditoria"<?= $values['tipo'] === 'auditoria' ? ' selected' : '' ?>>Auditoría / Audit</option>
                </select>
            </label>
            <label>Entidad / Entity
                <input name="entidad" list="entidades-certificaciones" maxlength="200"
                    value="<?= e($values['entidad']) ?>" autocomplete="off">
                <datalist id="entidades-certificaciones">
                    <option value="MTC"></option>
                    <?php foreach ($entities as $entity): ?>
                        <?php if (strcasecmp((string) $entity, 'MTC') !== 0): ?>
                            <option value="<?= e($entity) ?>"></option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </datalist>
            </label>
            <label>Fecha de Emisión / Issue Date<input type="date" name="fecha_documento" value="<?= e($values['fecha_documento']) ?>"></label>
            <label>Fecha de Vencimiento / Expiration Date<input type="date" name="fecha_vencimiento" value="<?= e($values['fecha_vencimiento']) ?>"></label>
            <label class="certifications-description">Descripción / Description<input name="descripcion" maxlength="1000" value="<?= e($values['descripcion']) ?>"></label>
            <label class="certifications-file">PDF (máx. 50 MB)<input type="file" name="archivo" accept=".pdf,application/pdf" required></label>
        </div>
        <div class="clients-form-actions"><button type="submit">Subir PDF / Upload PDF</button></div>
    </form>
</section>
<?php endif; ?>

<section class="card clients-card">
    <h2>Documentos disponibles / Available documents</h2>
    <?php if (!$documents): ?>
        <p class="muted">No hay documentos disponibles / No documents are available.</p>
    <?php else: ?>
    <div class="table-wrap">
        <table class="clients-table">
            <thead>
                <tr>
                    <th scope="col">Documento / Document</th>
                    <th scope="col">Tipo / Type</th>
                    <th scope="col">Entidad / Entity</th>
                    <th scope="col">Fecha de Emisión / Issue Date</th>
                    <th scope="col">Fecha de Vencimiento / Expiration Date</th>
                    <th scope="col">Acciones / Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($documents as $document): ?>
                <tr>
                    <td data-label="Documento / Document">
                        <strong><?= e($document['titulo']) ?></strong>
                        <?php if ($document['descripcion'] !== ''): ?><br><span class="muted"><?= e($document['descripcion']) ?></span><?php endif; ?>
                        <br><span class="muted"><?= e($document['nombre_archivo']) ?></span>
                    </td>
                    <td data-label="Tipo / Type"><?= $document['tipo'] === 'certificacion' ? 'Certificaciones' : 'Auditoría / Audit' ?></td>
                    <td data-label="Entidad / Entity"><?= $document['entidad'] !== '' ? e($document['entidad']) : '—' ?></td>
                    <td data-label="Fecha de Emisión / Issue Date"><?= $document['fecha_documento'] !== null ? e($document['fecha_documento']) : '—' ?></td>
                    <td data-label="Fecha de Vencimiento / Expiration Date"><?= $document['fecha_vencimiento'] !== null ? e($document['fecha_vencimiento']) : '—' ?></td>
                    <td data-label="Acciones / Actions">
                        <div class="actions certification-actions">
                            <a class="icon-action icon-action-view"
                                href="certificaciones-auditorias.php?archivo=<?= (int) $document['id'] ?>"
                                target="_blank" rel="noopener noreferrer"
                                title="Ver PDF / View PDF" aria-label="Ver PDF / View PDF">
                                <svg viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"></path>
                                    <circle cx="12" cy="12" r="2.8"></circle>
                                </svg>
                            </a>
                            <a class="icon-action icon-action-download"
                                href="certificaciones-auditorias.php?archivo=<?= (int) $document['id'] ?>&amp;descargar=1"
                                title="Descargar PDF / Download PDF" aria-label="Descargar PDF / Download PDF">
                                <svg viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="M12 3v11m-4-4 4 4 4-4M5 16v4h14v-4"></path>
                                </svg>
                            </a>
                            <?php if ($canDelete): ?>
                            <form method="post" class="inline">
                                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                <input type="hidden" name="accion" value="eliminar">
                                <input type="hidden" name="id" value="<?= (int) $document['id'] ?>">
                                <button type="submit" class="icon-action icon-action-delete"
                                    title="Eliminar / Delete" aria-label="Eliminar / Delete"
                                    onclick="return confirm('¿Eliminar este documento? / Delete this document?')">
                                    <svg viewBox="0 0 24 24" aria-hidden="true">
                                        <path d="M4 7h16M9 7V4h6v3m3 0-1 13H7L6 7m4 4v5m4-5v5"></path>
                                    </svg>
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>
<?php portalEnd(); ?>
