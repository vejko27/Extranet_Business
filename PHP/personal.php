<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/personal-campos.php';
require __DIR__ . '/personal-archivos.php';
exigirPermiso('Recursos Humanos', 'ver');
header('Cache-Control: no-store, private');

$canCreate = puede('Recursos Humanos', 'crear');
$canEdit = puede('Recursos Humanos', 'editar');
$canDelete = puede('Recursos Humanos', 'eliminar');
$error = '';
$notice = $_SESSION['personal_notice'] ?? '';
unset($_SESSION['personal_notice']);
$coreFields = [
    'apellido_paterno' => ['Apellido paterno', 'text', 100],
    'apellido_materno' => ['Apellido materno', 'text', 100],
    'nombres' => ['Nombres', 'text', 100],
    'dni' => ['DNI N°', 'text', 30],
    'carnet_extranjeria' => ['Carnet de extranjería N°', 'text', 30],
    'pasaporte' => ['Pasaporte N°', 'text', 30],
    'puesto' => ['Puesto de trabajo', 'text', 150],
    'sede' => ['Sede donde labora', 'text', 150],
    'ingreso' => ['Fecha de ingreso a planilla', 'date', 10],
    'celular' => ['Celular', 'text', 40],
];

function personalValue(mixed $value, array $field, ?string $existingValue = null): string
{
    if (!is_string($value)) {
        throw new InvalidArgumentException('Revisa los valores ingresados.');
    }
    $value = trim($value);
    $type = $field[1];
    $max = is_int($field[2] ?? null) ? $field[2] : ($type === 'textarea' ? 2000 : 255);
    if (mb_strlen($value, 'UTF-8') > $max) {
        throw new InvalidArgumentException('El campo «' . $field[0] . '» es demasiado largo.');
    }
    if ($value !== '' && $type === 'date') {
        $date = DateTime::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException('Revisa la fecha de «' . $field[0] . '».');
        }
    }
    if ($value !== '' && $type === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Revisa el correo electrónico.');
    }
    if ($value !== '' && $type === 'number' && (!ctype_digit($value) || (int) $value > 1000)) {
        throw new InvalidArgumentException('Revisa el campo «' . $field[0] . '».');
    }
    if ($value !== '' && $type === 'boolean' && !in_array($value, ['Sí', 'No'], true)) {
        throw new InvalidArgumentException('Revisa el campo «' . $field[0] . '».');
    }
    if ($value !== '' && $type === 'select' && !in_array($value, $field[2], true)
        && ($existingValue === null || $value !== trim($existingValue))) {
        throw new InvalidArgumentException('Revisa el campo «' . $field[0] . '».');
    }
    return $value;
}

function personalInput(string $name, array $field, string $value, bool $readOnly, bool $required = false, ?string $existingValue = null): void
{
    $type = $field[1];
    $disabled = $readOnly ? ' disabled' : '';
    $requiredAttr = $required ? ' required' : '';
    echo '<label><span>' . e($field[0]) . '</span>';
    if ($type === 'select' || $type === 'boolean') {
        $options = $type === 'boolean' ? ['Sí', 'No'] : $field[2];
        echo '<select name="' . e($name) . '"' . $disabled . $requiredAttr . '><option value="">— Seleccionar —</option>';
        foreach ($options as $option) {
            echo '<option value="' . e($option) . '"' . ($value === $option ? ' selected' : '') . '>' . e($option) . '</option>';
        }
        $existingValue = $existingValue === null ? '' : trim($existingValue);
        if ($existingValue !== '' && !in_array($existingValue, $options, true)) {
            echo '<option value="' . e($existingValue) . '"' . (trim($value) === $existingValue ? ' selected' : '') . '>' . e($existingValue) . ' (existente)</option>';
        }
        echo '</select>';
    } elseif ($type === 'textarea') {
        echo '<textarea name="' . e($name) . '" maxlength="2000"' . $disabled . '>' . e($value) . '</textarea>';
    } else {
        $max = is_int($field[2] ?? null) ? $field[2] : 255;
        echo '<input type="' . e($type) . '" name="' . e($name) . '" value="' . e($value) . '"'
            . ($type === 'number' ? ' min="0" max="1000"' : ($type === 'date' ? '' : ' maxlength="' . $max . '"'))
            . $disabled . $requiredAttr . '>';
    }
    echo '</label>';
}

function personalRepeat(string $key, int|string $index, array $fields, array $values, bool $readOnly, string $label, array $existingContracts = []): void
{
    echo '<div class="personal-repeat"><div class="personal-repeat-heading"><strong>' . e($label) . '</strong>';
    if (!$readOnly) {
        echo '<button type="button" class="button personal-remove" hidden>Quitar</button>';
    }
    echo '</div><div class="personal-grid">';
    $origin = $key === 'contratos' && is_string($values['_origen'] ?? null) ? $values['_origen'] : '';
    if ($key === 'contratos' && !$readOnly) {
        echo '<input type="hidden" name="' . e($key . '[' . $index . '][_origen]') . '" value="' . e($origin) . '">';
    }
    foreach ($fields as $fieldKey => $field) {
        $existingValue = $key === 'contratos' && $fieldKey === 'tipo'
            ? personalOriginalContractType($existingContracts, $origin) : null;
        personalInput($key . '[' . $index . '][' . $fieldKey . ']', $field, (string) ($values[$fieldKey] ?? ''), $readOnly, false, $existingValue);
    }
    echo '</div></div>';
}

function personalOriginalContractType(array $contracts, mixed $origin): ?string
{
    if (!is_string($origin) || !ctype_digit($origin)) {
        return null;
    }
    $value = $contracts[(int) $origin]['tipo'] ?? null;
    return is_string($value) ? $value : null;
}

function personalStoredData(string $json): array
{
    $stored = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($stored) || !is_array($stored['campos'] ?? null) || !is_array($stored['repetidos'] ?? null)) {
        throw new RuntimeException('Los datos de la ficha no tienen el formato esperado.');
    }
    return $stored;
}

$catalogFields = ['banco', 'banco_cts', 'regimen_pensionario'];
$existingData = [];
$existingContracts = [];
$idValue = $_GET['id'] ?? $_POST['id'] ?? '';
$id = is_string($idValue) && ctype_digit($idValue) ? (int) $idValue : 0;
$mode = is_string($_GET['modo'] ?? null) ? $_GET['modo'] : '';
$record = null;
$data = [];
$validatedRepeats = [];
$showForm = false;
$readOnly = true;

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && $_POST === [] && $_FILES === []) {
            http_response_code(413);
            exit('La carga supera el límite configurado en el servidor.');
        }
        if (!validCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            exit('La sesión del formulario ha caducado. Vuelve a cargar la página.');
        }
        $action = is_string($_POST['accion'] ?? null) ? $_POST['accion'] : '';
        if (in_array($action, ['archivar', 'restaurar', 'cese'], true)) {
            if (($action === 'cese' && !$canEdit) || ($action !== 'cese' && !$canDelete)) {
                http_response_code(403);
                exit('Acceso denegado.');
            }
            if ($id < 1) {
                throw new InvalidArgumentException('Ficha no válida.');
            }
            if ($action === 'cese') {
                $date = personalValue($_POST['fecha_cese'] ?? '', ['Fecha de cese', 'date']);
                if ($date === '') {
                    throw new InvalidArgumentException('Indica la fecha de cese.');
                }
                $statement = $db->prepare("UPDATE personal SET estado = 'inactivo', fecha_cese = ? WHERE id = ? AND archivado = 0 AND estado = 'activo'");
                $statement->execute([$date, $id]);
            } else {
                $statement = $db->prepare('UPDATE personal SET archivado = ? WHERE id = ? AND archivado = ?');
                $statement->execute([$action === 'archivar' ? 1 : 0, $id, $action === 'archivar' ? 0 : 1]);
            }
            if ($statement->rowCount() !== 1) {
                throw new InvalidArgumentException('La ficha no existe o ya cambió de estado.');
            }
            $_SESSION['personal_notice'] = 'Ficha actualizada correctamente.';
            header('Location: personal.php' . ($action === 'restaurar' ? '?archivados=1' : ''), true, 303);
            exit;
        }
        if ($action !== 'guardar' || ($id === 0 && !$canCreate) || ($id > 0 && !$canEdit)) {
            http_response_code(403);
            exit('Acceso denegado.');
        }
        $showForm = true;
        $readOnly = false;
        $record = [];
        if ($id > 0) {
            $statement = $db->prepare('SELECT datos FROM personal WHERE id = ? AND archivado = 0');
            $statement->execute([$id]);
            $storedJson = $statement->fetchColumn();
            if ($storedJson === false) {
                throw new InvalidArgumentException('La ficha no existe o está archivada.');
            }
            $stored = personalStoredData($storedJson);
            $existingData = $stored['campos'];
            $existingContracts = $stored['repetidos']['contratos'] ?? [];
            if (!is_array($existingContracts)) {
                throw new RuntimeException('Los contratos no tienen el formato esperado.');
            }
        }
        foreach ($coreFields as $key => $field) {
            $record[$key] = is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
        }
        foreach ($personalSections as $fields) {
            foreach ($fields as $key => $field) {
                $data[$key] = is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
            }
        }
        foreach ($personalRepeats as $key => $definition) {
            if (is_array($_POST[$key] ?? null)) {
                foreach ($_POST[$key] as $item) {
                    if (is_array($item)) {
                        $repeats[$key][] = array_map(static fn ($value): string => is_string($value) ? $value : '', $item);
                    }
                }
            }
        }
        if (($_POST['formulario_completo'] ?? '') !== '1') {
            throw new InvalidArgumentException('El formulario está incompleto. Revisa el límite max_input_vars del servidor.');
        }
        foreach ($coreFields as $key => $field) {
            $record[$key] = personalValue($_POST[$key] ?? '', $field);
        }
        foreach ($personalSections as $fields) {
            foreach ($fields as $key => $field) {
                $existingValue = in_array($key, $catalogFields, true) && is_string($existingData[$key] ?? null)
                    ? $existingData[$key] : null;
                $data[$key] = personalValue($_POST[$key] ?? '', $field, $existingValue);
            }
        }
        foreach ($personalRepeats as $key => $definition) {
            $items = $_POST[$key] ?? [];
            if (!is_array($items) || count($items) > 50) {
                throw new InvalidArgumentException('Revisa la cantidad de registros en ' . $definition[0] . '.');
            }
            foreach ($items as $item) {
                if (!is_array($item)) {
                    throw new InvalidArgumentException('Revisa los registros de ' . $definition[0] . '.');
                }
                $clean = [];
                foreach ($definition[2] as $fieldKey => $field) {
                    $existingValue = $key === 'contratos' && $fieldKey === 'tipo'
                        ? personalOriginalContractType($existingContracts, $item['_origen'] ?? null) : null;
                    $clean[$fieldKey] = personalValue($item[$fieldKey] ?? '', $field, $existingValue);
                }
                if (implode('', $clean) !== '') {
                    $validatedRepeats[$key][] = $clean;
                }
            }
        }
        if ($record['apellido_paterno'] === '' || $record['nombres'] === ''
            || ($record['dni'] === '' && $record['carnet_extranjeria'] === '' && $record['pasaporte'] === '')
        ) {
            throw new InvalidArgumentException('Indica nombres, apellido paterno y al menos un documento de identidad.');
        }
        $photo = null;
        if (($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $photo = personalArchivo($_FILES['foto'], 5 * 1024 * 1024, false);
        }
        $json = json_encode(['campos' => $data, 'repetidos' => $validatedRepeats], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $values = array_values($record);
        $values[8] = $values[8] === '' ? null : $values[8];
        $db->beginTransaction();
        if ($id > 0) {
            $statement = $db->prepare('SELECT datos FROM personal WHERE id = ? AND archivado = 0 FOR UPDATE');
            $statement->execute([$id]);
            $storedJson = $statement->fetchColumn();
            if ($storedJson === false) {
                throw new InvalidArgumentException('La ficha no existe o está archivada.');
            }
            $stored = personalStoredData($storedJson);
            $existingData = $stored['campos'];
            $existingContracts = $stored['repetidos']['contratos'] ?? [];
            if (!is_array($existingContracts)) {
                throw new RuntimeException('Los contratos no tienen el formato esperado.');
            }
            foreach ($personalSections as $fields) {
                foreach ($fields as $key => $field) {
                    if (in_array($key, $catalogFields, true)) {
                        $existingValue = is_string($existingData[$key] ?? null) ? $existingData[$key] : null;
                        personalValue($data[$key], $field, $existingValue);
                    }
                }
                foreach ($_POST['contratos'] ?? [] as $item) {
                    $existingValue = personalOriginalContractType($existingContracts, $item['_origen'] ?? null);
                    personalValue($item['tipo'] ?? '', $personalRepeats['contratos'][2]['tipo'], $existingValue);
                }
            }
            $statement = $db->prepare('UPDATE personal SET apellido_paterno=?, apellido_materno=?, nombres=?, dni=?, carnet_extranjeria=?, pasaporte=?, puesto=?, sede=?, ingreso=?, celular=?, datos=? WHERE id=?');
            $statement->execute([...$values, $json, $id]);
        } else {
            $statement = $db->prepare('INSERT INTO personal (apellido_paterno, apellido_materno, nombres, dni, carnet_extranjeria, pasaporte, puesto, sede, ingreso, celular, datos) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $statement->execute([...$values, $json]);
            $id = (int) $db->lastInsertId();
        }
        if ($photo !== null) {
            $statement = $db->prepare('UPDATE personal SET foto = ?, foto_tipo = ? WHERE id = ?');
            $statement->execute([$photo['contenido'], $photo['tipo'], $id]);
        } elseif (isset($_POST['quitar_foto'])) {
            $statement = $db->prepare('UPDATE personal SET foto = NULL, foto_tipo = NULL WHERE id = ?');
            $statement->execute([$id]);
        }
        $db->commit();
        $_SESSION['personal_notice'] = 'Ficha guardada correctamente.';
        header('Location: personal.php?id=' . $id . '&modo=ver', true, 303);
        exit;
    }

    if ($id > 0) {
        $statement = $db->prepare('SELECT id, apellido_paterno, apellido_materno, nombres, dni, carnet_extranjeria, pasaporte, puesto, sede, ingreso, celular, estado, fecha_cese, archivado, datos, foto IS NOT NULL AS tiene_foto FROM personal WHERE id = ?');
        $statement->execute([$id]);
        $record = $statement->fetch();
        if (!$record) {
            http_response_code(404);
            exit('Ficha no encontrada.');
        }
        $stored = personalStoredData($record['datos']);
        $data = $stored['campos'];
        $existingData = $data;
        $repeats = $stored['repetidos'];
        $existingContracts = $repeats['contratos'] ?? [];
        if (!is_array($existingContracts)) {
            throw new RuntimeException('Los contratos no tienen el formato esperado.');
        }
        foreach ($existingContracts as $index => $contract) {
            if (!is_array($contract)) {
                throw new RuntimeException('Un contrato no tiene el formato esperado.');
            }
            $repeats['contratos'][$index]['_origen'] = (string) $index;
        }
        $showForm = true;
        $readOnly = $mode !== 'editar' || !$canEdit || (int) $record['archivado'] === 1;
    } elseif ($mode === 'crear') {
        if (!$canCreate) {
            http_response_code(403);
            exit('Acceso denegado.');
        }
        $record = [];
        $showForm = true;
        $readOnly = false;
    }

    if (!$showForm) {
        $archived = ($_GET['archivados'] ?? '') === '1';
        $search = is_string($_GET['buscar'] ?? null) ? trim($_GET['buscar']) : '';
        if (mb_strlen($search, 'UTF-8') > 100) {
            throw new InvalidArgumentException('La búsqueda es demasiado larga.');
        }
        $statement = $db->prepare("SELECT id, apellido_paterno, apellido_materno, nombres, dni, carnet_extranjeria, pasaporte, puesto, sede, ingreso, celular, estado FROM personal WHERE archivado = ? AND CONCAT_WS(' ', apellido_paterno, apellido_materno, nombres, dni, carnet_extranjeria, pasaporte) LIKE ? ORDER BY apellido_paterno, apellido_materno, nombres");
        $statement->execute([$archived ? 1 : 0, '%' . $search . '%']);
        $records = $statement->fetchAll();
    }
} catch (InvalidArgumentException $exception) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    $error = $exception->getMessage();
    if (!$showForm) {
        http_response_code(400);
        exit(e($error));
    }
} catch (PDOException | RuntimeException | JsonException $exception) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('Smart Business personal: ' . $exception->getMessage());
    http_response_code(503);
    exit('No fue posible procesar la ficha. Contacta al administrador.');
}

portalStart('Recursos Humanos');
?>
<div class="clients-header">
    <?php portalBrand(); ?>
    <div><h1><?= $showForm ? 'Ficha de datos del personal' : 'Recursos Humanos' ?></h1><p><?= $showForm && $id > 0 ? e(trim(($record['apellido_paterno'] ?? '') . ' ' . ($record['apellido_materno'] ?? '') . ' ' . ($record['nombres'] ?? ''))) : 'Fichas de datos del personal.' ?></p>
        <?php if ($showForm && !empty($record['estado'])): ?><p>Estado: <?= e(ucfirst($record['estado'])) ?><?= !empty($record['fecha_cese']) ? ' · Fecha de cese: ' . e($record['fecha_cese']) : '' ?></p><?php endif; ?>
    </div>
</div>
<?php if ($notice !== ''): ?><p class="notice" role="status"><?= e($notice) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="notice error" role="alert"><?= e($error) ?> Si seleccionaste una foto, vuelve a seleccionarla.</p><?php endif; ?>

<?php if (!$showForm): ?>
<div class="personal-toolbar personal-list-toolbar">
    <form method="get" class="personal-search">
        <?php if ($archived): ?><input type="hidden" name="archivados" value="1"><?php endif; ?>
        <label><span class="sr-only">Buscar por nombre o documento</span><input name="buscar" placeholder="Buscar por nombre o documento" value="<?= e($search) ?>" maxlength="100"></label>
        <button type="submit">Buscar</button>
    </form>
    <div class="actions personal-list-toolbar-actions">
        <a class="button" href="personal.php<?= $archived ? '' : '?archivados=1' ?>"><?= $archived ? 'Ver fichas activas' : 'Fichas archivadas' ?></a>
        <?php if ($canCreate && !$archived): ?><a class="button" href="personal.php?modo=crear">+ Nueva ficha</a><?php endif; ?>
    </div>
</div>
<div class="card users-card personal-list-card"><div class="table-wrap">
<table class="users-table personal-list-table">
    <thead><tr><th>N°</th><th>Apellidos y nombres</th><th>Documento</th><th>Puesto</th><th>Sede</th><th>Ingreso</th><th>Celular</th><th>Estado</th><th>Acciones</th></tr></thead>
    <tbody>
    <?php foreach ($records as $index => $person): ?>
        <tr>
            <td data-label="N°"><?= $index + 1 ?></td><td data-label="Apellidos y nombres"><?= e(trim($person['apellido_paterno'] . ' ' . $person['apellido_materno'] . ', ' . $person['nombres'])) ?></td>
            <td data-label="Documento"><?= e($person['dni'] ?: ($person['carnet_extranjeria'] ?: $person['pasaporte'])) ?></td>
            <td data-label="Puesto"><?= e($person['puesto']) ?></td><td data-label="Sede"><?= e($person['sede']) ?></td><td data-label="Ingreso"><?= e($person['ingreso']) ?></td><td data-label="Celular"><?= e($person['celular']) ?></td><td data-label="Estado"><span class="users-badge <?= $person['estado'] === 'activo' ? 'users-badge-active' : 'users-badge-inactive' ?>"><?= e(ucfirst($person['estado'])) ?></span></td>
            <td data-label="Acciones"><div class="personal-list-actions">
                <div class="actions personal-row-actions">
                <a class="icon-action icon-action-download"
                    href="personal-documentos.php?id=<?= (int) $person['id'] ?>"
                    title="Documentos / Documents" aria-label="Documentos de <?= e(trim($person['apellido_paterno'] . ' ' . $person['nombres'])) ?>">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h8l4 4v14H6V3Z"></path><path d="M14 3v5h5M9 12h6M9 16h6"></path></svg>
                </a>
                <a class="icon-action icon-action-view"
                    href="personal.php?id=<?= (int) $person['id'] ?>&amp;modo=ver"
                    title="Ver ficha / View record" aria-label="Ver ficha de <?= e(trim($person['apellido_paterno'] . ' ' . $person['nombres'])) ?>">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"></path><circle cx="12" cy="12" r="2.8"></circle></svg>
                </a>
                <?php if (!$archived && $canEdit): ?>
                <a class="icon-action icon-action-view"
                    href="personal.php?id=<?= (int) $person['id'] ?>&amp;modo=editar"
                    title="Editar / Edit" aria-label="Editar ficha de <?= e(trim($person['apellido_paterno'] . ' ' . $person['nombres'])) ?>">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14 5 5 5M4 20l4.5-1 10-10a2.1 2.1 0 0 0-3-3l-10 10L4 20Z"></path><path d="m13.5 7.5 3 3"></path></svg>
                </a>
                <?php endif; ?>
                <?php if ($canDelete): ?>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="id" value="<?= (int) $person['id'] ?>">
                        <input type="hidden" name="accion" value="<?= $archived ? 'restaurar' : 'archivar' ?>">
                        <button type="submit" class="icon-action icon-action-<?= $archived ? 'view' : 'delete' ?>"
                            title="<?= $archived ? 'Restaurar / Restore' : 'Archivar / Archive' ?>"
                            aria-label="<?= $archived ? 'Restaurar' : 'Archivar' ?> ficha de <?= e(trim($person['apellido_paterno'] . ' ' . $person['nombres'])) ?>">
                            <?php if ($archived): ?>
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7v5h5M5 12a7 7 0 1 0 2-5"></path></svg>
                            <?php else: ?>
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16v13H4V7Zm-1-4h18v4H3V3Zm6 8h6"></path></svg>
                            <?php endif; ?>
                        </button>
                    </form>
                <?php endif; ?>
                </div>
                <?php if (!$archived && $canEdit && $person['estado'] === 'activo'): ?>
                    <details class="personal-termination">
                        <summary class="icon-action-summary" title="Dar de baja / Terminate employment"
                            aria-label="Dar de baja a <?= e(trim($person['apellido_paterno'] . ' ' . $person['nombres'])) ?>">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 8a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM3 21v-2a6 6 0 0 1 10-4.5M16 13l5 5m0-5-5 5"></path></svg>
                        </summary>
                        <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="id" value="<?= (int) $person['id'] ?>"><input type="hidden" name="accion" value="cese"><label>Fecha de cese <input type="date" name="fecha_cese" required></label><button type="submit">Confirmar baja</button></form>
                    </details>
                <?php endif; ?>
            </div></td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$records): ?><tr><td colspan="9">No hay fichas para mostrar.</td></tr><?php endif; ?>
    </tbody>
</table></div></div>
<?php else: ?>
<div class="personal-toolbar personal-no-print">
    <div class="actions">
        <a class="button" href="personal.php">Volver</a>
        <?php if ($id > 0): ?><a class="button" href="personal-documentos.php?id=<?= $id ?>">Documentos</a><?php endif; ?>
        <?php if ($id > 0 && $readOnly && $canEdit && empty($record['archivado'])): ?><a class="button" href="personal.php?id=<?= $id ?>&amp;modo=editar">Editar</a><?php endif; ?>
        <button type="button" class="personal-print" hidden>Imprimir</button>
    </div>
</div>
<form method="post" enctype="multipart/form-data" id="personal-form">
    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
    <input type="hidden" name="accion" value="guardar"><input type="hidden" name="id" value="<?= $id ?>">
    <section class="card personal-card">
        <h2>Información del empleado</h2>
        <?php if (!empty($record['tiene_foto'])): ?><img class="personal-photo" src="personal-documentos.php?id=<?= $id ?>&amp;foto=1" alt="Foto del empleado"><?php endif; ?>
        <?php if (!$readOnly): ?>
            <div class="personal-grid personal-no-print"><label><span>Foto del empleado (JPG o PNG, máximo 5 MB)</span><input type="file" name="foto" accept="image/jpeg,image/png"></label>
            <?php if (!empty($record['tiene_foto'])): ?><label class="personal-check"><input type="checkbox" name="quitar_foto" value="1"> Quitar la foto actual</label><?php endif; ?></div>
        <?php endif; ?>
        <div class="personal-grid">
            <?php foreach ($coreFields as $key => $field): personalInput($key, $field, (string) ($record[$key] ?? ''), $readOnly, in_array($key, ['apellido_paterno', 'nombres'], true)); endforeach; ?>
        </div><p class="muted">Indica al menos un documento de identidad.</p>
        <div class="personal-grid"><?php foreach ($personalSections['Información del empleado'] as $key => $field): personalInput($key, $field, (string) ($data[$key] ?? ''), $readOnly); endforeach; ?></div>
    </section>
    <?php foreach ($personalSections as $section => $fields): ?>
        <?php if ($section === 'Información del empleado') continue; ?>
        <section class="card personal-card"><h2><?= e($section) ?></h2><div class="personal-grid">
            <?php foreach ($fields as $key => $field):
                $existingValue = in_array($key, $catalogFields, true) && is_string($existingData[$key] ?? null) ? $existingData[$key] : null;
                personalInput($key, $field, (string) ($data[$key] ?? ''), $readOnly, false, $existingValue);
            endforeach; ?>
        </div></section>
    <?php endforeach; ?>
    <?php foreach ($personalRepeats as $key => $definition): ?>
        <section class="card personal-card"><h2><?= e($definition[0]) ?></h2><div class="personal-repeat-list" data-repeat="<?= e($key) ?>">
            <?php foreach (($repeats[$key] ?? [[]]) as $index => $values): personalRepeat($key, $index, $definition[2], $values, $readOnly, $definition[1], $existingContracts); endforeach; ?>
        </div>
        <?php if (!$readOnly): ?>
            <template id="template-<?= e($key) ?>"><?php personalRepeat($key, '__INDEX__', $definition[2], [], false, $definition[1]); ?></template>
            <button type="button" class="personal-add" data-repeat="<?= e($key) ?>" hidden>+ Agregar <?= e($definition[1]) ?></button>
        <?php endif; ?>
        </section>
    <?php endforeach; ?>
    <?php if (!$readOnly): ?><input type="hidden" name="formulario_completo" value="1"><button type="submit" class="personal-no-print">Guardar ficha</button><?php endif; ?>
</form>
<?php endif; ?>
<script src="../Desarrollos_JS/personal.js?v=<?= filemtime(dirname(__DIR__) . '/Desarrollos_JS/personal.js') ?>" defer></script>
<?php portalEnd(); ?>
