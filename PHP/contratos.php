<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/personal-campos.php';
require __DIR__ . '/vencimientos.php';
exigirPermiso('Recursos Humanos', 'ver');
header('Cache-Control: no-store, private');

$idValue = $_GET['id'] ?? '';
$searchValue = $_GET['buscar'] ?? '';
$order = $_GET['orden'] ?? '';
$color = $_GET['color'] ?? '1';
if (!is_string($idValue) || ($idValue !== '' && (!ctype_digit($idValue) || (int) $idValue < 1))
    || !is_string($searchValue) || mb_strlen($searchValue, 'UTF-8') > 100
    || !is_string($order) || !in_array($order, ['', 'vencimiento'], true)
    || !is_string($color) || !in_array($color, ['0', '1'], true)
) {
    http_response_code(400);
    exit('Revisa la persona o el texto de búsqueda.');
}
$id = $idValue === '' ? 0 : (int) $idValue;
$search = trim($searchValue);
$contractFields = $personalRepeats['contratos'][2];
$today = new DateTimeImmutable('today');
$counts = ['vigente' => 0, 'por-vencer' => 0, 'vencido' => 0, 'pendiente' => 0, 'no-vence' => 0, 'sin-contrato' => 0];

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
        if (!$items) {
            $counts['sin-contrato']++;
            $contracts[] = ['person' => $person, 'fields' => null, 'status' => 'sin-contrato', 'label' => 'Sin contrato', 'days' => null];
            continue;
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
        }
        $item = end($items);
        [$status, $label, $days] = estadoVencimientoContrato($item['tipo'], $item['fin'], $today);
        $counts[$status]++;
        $contracts[] = ['person' => $person, 'fields' => $item, 'status' => $status, 'label' => $label, 'days' => $days];
    }
    if ($order === 'vencimiento') {
        usort($contracts, static function (array $a, array $b): int {
            $rank = static fn (?int $days): int => $days === null ? 2 : ($days > 0 ? 0 : 1);
            return ($rank($a['days']) <=> $rank($b['days']))
                ?: (($a['days'] ?? 0) <=> ($b['days'] ?? 0))
                ?: strcmp(nombrePersonalContrato($a['person']), nombrePersonalContrato($b['person']));
        });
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
    <div><h1>Contratos</h1><p>Seguimiento de contratos del personal registrado.</p></div>
</div>
<?php if ($id > 0): ?>
    <section class="card personal-card">
        <h2>Último contrato y período laboral</h2>
        <p><?= e(nombrePersonalContrato($records[0])) ?> · <?= e(estadoPersonalContrato($records[0])) ?></p>
        <p><a href="contratos.php">Volver a contratos</a></p>
        <?php foreach ($contracts as $contract): if ($contract['fields'] === null) continue; ?>
            <div class="personal-repeat">
                <div class="personal-repeat-heading"><strong>Contrato</strong></div>
                <div class="personal-grid">
                    <?php foreach ($contractFields as $key => $field): ?>
                        <label><span><?= e($field[0]) ?></span><input type="<?= e($field[1] === 'select' ? 'text' : $field[1]) ?>" value="<?= e($contract['fields'][$key]) ?>" readonly></label>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if ($counts['sin-contrato']): ?><p>Esta persona no tiene contratos registrados.</p><?php endif; ?>
    </section>
<?php else: ?>
    <div class="contracts-summary contracts-summary-list" aria-label="Resumen de vencimientos">
        <div class="contracts-summary-title">Estados</div>
        <div class="contracts-summary-vigente"><strong>7 o más días</strong><span>Vigente · <?= $counts['vigente'] ?></span></div>
        <div class="contracts-summary-por-vencer"><strong>1 a 6 días</strong><span>Por vencer · <?= $counts['por-vencer'] ?></span></div>
        <div class="contracts-summary-vencido"><strong>0 o menos días</strong><span>Vencido · <?= $counts['vencido'] ?></span></div>
        <div class="contracts-summary-pendiente"><strong>Fecha pendiente</strong><span>Sin fecha de fin · <?= $counts['pendiente'] ?></span></div>
        <div class="contracts-summary-pendiente"><strong>No vence</strong><span>Contratos indeterminados · <?= $counts['no-vence'] ?></span></div>
        <div class="contracts-summary-sin-contrato"><strong>Sin contrato</strong><span><?= $counts['sin-contrato'] ?> persona(s)</span></div>
    </div>
    <section class="card clients-card contracts-card">
        <form method="get" class="contracts-search">
            <label class="sr-only" for="contracts-query">Buscar por nombre o documento</label>
            <input id="contracts-query" name="buscar" value="<?= e($search) ?>" maxlength="100" placeholder="Buscar por nombre o documento">
            <?php if ($order !== ''): ?><input type="hidden" name="orden" value="<?= e($order) ?>"><?php endif; ?>
            <?php if ($color === '0'): ?><input type="hidden" name="color" value="0"><?php endif; ?>
            <button type="submit">Buscar</button>
            <?php if ($search !== ''): ?><a class="button button-secondary" href="contratos.php">Limpiar</a><?php endif; ?>
        </form>
        <div class="contracts-actions">
            <form method="get" class="personal-search">
                <label><span>Seleccionar persona</span>
                    <select name="id">
                        <option value="">Todas las personas</option>
                        <?php foreach ($people as $person): ?>
                            <option value="<?= (int) $person['id'] ?>"><?= e(nombrePersonalContrato($person) . ' (' . estadoPersonalContrato($person) . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit" class="button-secondary">Ver contratos</button>
            </form>
            <form method="get" class="contracts-options">
                <?php if ($search !== ''): ?><input type="hidden" name="buscar" value="<?= e($search) ?>"><?php endif; ?>
                <?php if ($color === '0'): ?><input type="hidden" name="color" value="0"><?php endif; ?>
                <button type="submit" name="orden" value="<?= $order === 'vencimiento' ? '' : 'vencimiento' ?>" class="button-secondary" aria-pressed="<?= $order === 'vencimiento' ? 'true' : 'false' ?>">Próximo a vencer</button>
            </form>
            <form method="get" class="contracts-options">
                <?php if ($search !== ''): ?><input type="hidden" name="buscar" value="<?= e($search) ?>"><?php endif; ?>
                <?php if ($order !== ''): ?><input type="hidden" name="orden" value="<?= e($order) ?>"><?php endif; ?>
                <button type="submit" name="color" value="<?= $color === '1' ? '0' : '1' ?>" class="button-secondary" aria-pressed="<?= $color === '1' ? 'true' : 'false' ?>">Color</button>
            </form>
        </div>
        <p class="muted">Mostrando <?= count($contracts) ?> registro(s): el último contrato de la ficha por persona. Estados calculados según la fecha de vencimiento; las fichas inactivas o archivadas se indican junto al nombre.</p>
        <div class="table-wrap">
        <table class="users-table contracts-table contracts-list-table<?= $color === '1' ? ' contracts-table-colored' : '' ?>">
            <thead><tr><th>Trabajador</th><th>Documento</th><th>Tipo de contrato</th><th>Fecha de inicio</th><th>Fecha de vencimiento</th><th>Días disponibles</th><th>Estado</th></tr></thead>
            <tbody>
            <?php foreach ($contracts as $contract): $person = $contract['person']; $fields = $contract['fields']; ?>
                <tr class="contracts-row-<?= e($contract['status']) ?>">
                    <td data-label="Trabajador"><a href="contratos.php?id=<?= (int) $person['id'] ?>"><?= e(nombrePersonalContrato($person)) ?></a><?php if ($person['estado'] !== 'activo' || (int) $person['archivado'] === 1): ?><small><?= e(estadoPersonalContrato($person)) ?></small><?php endif; ?></td>
                    <td data-label="Documento"><?= e($person['dni'] ?: ($person['carnet_extranjeria'] ?: $person['pasaporte'])) ?></td>
                    <td data-label="Tipo de contrato"><?= e($fields['tipo'] ?? '—') ?></td>
                    <td data-label="Fecha de inicio"><?= e(isset($fields['inicio']) && $fields['inicio'] !== '' ? fechaContrato($fields['inicio']) : '—') ?></td>
                    <td data-label="Fecha de vencimiento"><?= e(isset($fields['fin']) && $fields['fin'] !== '' ? fechaContrato($fields['fin']) : '—') ?></td>
                    <td data-label="Días disponibles"><?= $contract['days'] !== null ? $contract['days'] : '—' ?></td>
                    <td data-label="Estado"><strong><?= e($contract['label']) ?></strong></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$contracts): ?><tr><td colspan="7">No hay registros para mostrar.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div></section>
<?php endif; ?>
<?php portalEnd(); ?>
