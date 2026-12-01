<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/personal-campos.php';
exigirPermiso('Recursos Humanos', 'ver');
header('Cache-Control: no-store, private');

$idValue = $_GET['id'] ?? '';
$searchValue = $_GET['buscar'] ?? '';
if (!is_string($idValue) || ($idValue !== '' && (!ctype_digit($idValue) || (int) $idValue < 1))
    || !is_string($searchValue) || mb_strlen($searchValue, 'UTF-8') > 100
) {
    http_response_code(400);
    exit('Revisa la persona o el texto de búsqueda.');
}
$id = $idValue === '' ? 0 : (int) $idValue;
$search = trim($searchValue);
$contractFields = $personalRepeats['contratos'][2];

try {
    $people = $db->query(
        'SELECT id, apellido_paterno, apellido_materno, nombres, dni, carnet_extranjeria, pasaporte, estado, archivado
         FROM personal ORDER BY apellido_paterno, apellido_materno, nombres, id'
    )->fetchAll();

    $sql = 'SELECT id, apellido_paterno, apellido_materno, nombres, dni, carnet_extranjeria, pasaporte, estado, archivado, datos FROM personal';
    $params = [];
    if ($id > 0) {
        $sql .= ' WHERE id = ?';
        $params[] = $id;
    } elseif ($search !== '') {
        $sql .= " WHERE CONCAT_WS(' ', apellido_paterno, apellido_materno, nombres, dni, carnet_extranjeria, pasaporte) LIKE ?";
        $params[] = '%' . $search . '%';
    }
    $sql .= ' ORDER BY apellido_paterno, apellido_materno, nombres, id';
    $statement = $db->prepare($sql);
    $statement->execute($params);
    $records = $statement->fetchAll();
    if ($id > 0 && !$records) {
        http_response_code(404);
        exit('Persona no encontrada.');
    }

    $contracts = [];
    foreach ($records as $person) {
        $data = json_decode($person['datos'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data) || !is_array($data['repetidos'] ?? null)) {
            throw new RuntimeException('Los datos de contratos no tienen el formato esperado.');
        }
        $items = array_key_exists('contratos', $data['repetidos']) ? $data['repetidos']['contratos'] : [];
        if (!is_array($items)) {
            throw new RuntimeException('Los contratos no tienen el formato esperado.');
        }
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new RuntimeException('Un contrato no tiene el formato esperado.');
            }
            foreach ($contractFields as $key => $field) {
                if (!isset($item[$key]) || !is_string($item[$key])) {
                    throw new RuntimeException('Un campo del contrato no tiene el formato esperado.');
                }
            }
            $contracts[] = ['person' => $person, 'fields' => $item];
        }
    }
} catch (PDOException | RuntimeException | JsonException $exception) {
    error_log('Smart Business contratos: ' . $exception->getMessage());
    http_response_code(503);
    exit('No fue posible consultar los contratos. Contacta al administrador.');
}

function nombrePersonalContrato(array $person): string
{
    return trim($person['apellido_paterno'] . ' ' . $person['apellido_materno']) . ', ' . $person['nombres'];
}

function estadoPersonalContrato(array $person): string
{
    return ucfirst($person['estado']) . ((int) $person['archivado'] === 1 ? ' · ficha archivada' : '');
}

function fechaContrato(string $date): string
{
    if ($date === '') {
        return '';
    }
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);
    return $parsed && $parsed->format('Y-m-d') === $date ? $parsed->format('d/m/Y') : $date;
}

portalStart('Contratos');
?>
<div class="clients-header">
    <?php portalBrand(); ?>
    <div><h1>Contratos</h1><p>Consulta los contratos registrados en las fichas de Personal.</p></div>
</div>
<div class="personal-toolbar">
    <form method="get" class="personal-search">
        <label><span>Seleccionar persona</span>
            <select name="id">
                <option value="">Todas las personas</option>
                <?php foreach ($people as $person): ?>
                    <option value="<?= (int) $person['id'] ?>"<?= (int) $person['id'] === $id ? ' selected' : '' ?>><?= e(nombrePersonalContrato($person) . ' (' . estadoPersonalContrato($person) . ')') ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="submit">Ver contratos</button>
    </form>
    <form method="get" class="personal-search">
        <label><span>Buscar por nombre o documento</span><input name="buscar" value="<?= e($search) ?>" maxlength="100"></label>
        <button type="submit">Buscar</button>
    </form>
</div>

<?php if ($id > 0): ?>
    <section class="card personal-card">
        <h2>Contrato y período laboral</h2>
        <p><?= e(nombrePersonalContrato($records[0])) ?> · <?= e(estadoPersonalContrato($records[0])) ?></p>
        <?php foreach ($contracts as $contract): ?>
            <div class="personal-repeat">
                <div class="personal-repeat-heading"><strong>Contrato</strong></div>
                <div class="personal-grid">
                    <?php foreach ($contractFields as $key => $field): ?>
                        <label><span><?= e($field[0]) ?></span><input type="<?= e($field[1]) ?>" value="<?= e($contract['fields'][$key]) ?>" readonly></label>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if (!$contracts): ?><p>Esta persona no tiene contratos registrados.</p><?php endif; ?>
    </section>
<?php else: ?>
    <section class="card personal-card"><h2>Contratos registrados</h2><div class="table-wrap">
        <table class="users-table">
            <thead><tr><th>Personal</th><th>Documento</th><th>Estado</th><th>Tipo de contrato</th><th>Inicio</th><th>Fin</th><th>Detalle</th></tr></thead>
            <tbody>
            <?php foreach ($contracts as $contract): $person = $contract['person']; $fields = $contract['fields']; ?>
                <tr>
                    <td data-label="Personal"><?= e(nombrePersonalContrato($person)) ?></td>
                    <td data-label="Documento"><?= e($person['dni'] ?: ($person['carnet_extranjeria'] ?: $person['pasaporte'])) ?></td>
                    <td data-label="Estado"><?= e(estadoPersonalContrato($person)) ?></td>
                    <td data-label="Tipo de contrato"><?= e($fields['tipo']) ?></td>
                    <td data-label="Inicio"><?= e(fechaContrato($fields['inicio'])) ?></td>
                    <td data-label="Fin"><?= e(fechaContrato($fields['fin'])) ?></td>
                    <td data-label="Detalle"><a class="button" href="contratos.php?id=<?= (int) $person['id'] ?>">Ver contratos</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$contracts): ?><tr><td colspan="7">No hay contratos para mostrar.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div></section>
<?php endif; ?>
<?php portalEnd(); ?>
