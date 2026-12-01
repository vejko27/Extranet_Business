<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/vacaciones-calculo.php';
exigirPermiso('Entrega de boletas', 'ver');
header('Cache-Control: no-store, private');

$canEdit = puede('Entrega de boletas', 'editar');
$canViewPersonal = puede('Recursos Humanos', 'ver');
$periods = [
    'enero' => 'Enero', 'febrero' => 'Febrero', 'marzo' => 'Marzo',
    'abril' => 'Abril', 'mayo' => 'Mayo', 'junio' => 'Junio',
    'grat_julio' => 'Grat. julio', 'julio' => 'Julio', 'agosto' => 'Agosto',
    'septiembre' => 'Septiembre', 'octubre' => 'Octubre', 'noviembre' => 'Noviembre',
    'grat_diciembre' => 'Grat. diciembre', 'diciembre' => 'Diciembre',
];
$ctsPeriods = ['cts_mayo' => 'CTS mayo', 'cts_noviembre' => 'CTS noviembre'];
$deliveryPeriods = $periods + $ctsPeriods;
$states = ['pendiente' => 'Pendiente', 'entregado' => 'Entregado', 'no_aplica' => 'No aplica'];
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$yearValue = $isPost ? ($_POST['anio'] ?? '') : ($_GET['anio'] ?? (string) date('Y'));
$searchValue = $isPost ? ($_POST['buscar'] ?? '') : ($_GET['buscar'] ?? '');
if (!is_string($yearValue) || preg_match('/\A[0-9]{4}\z/', $yearValue) !== 1
    || !is_string($searchValue) || mb_strlen($searchValue, 'UTF-8') > 100
) {
    http_response_code(400);
    exit('Revisa el año y el texto de búsqueda.');
}
$year = (int) $yearValue;
$search = trim($searchValue);
$notice = $_SESSION['entrega_boletas_notice'] ?? '';
unset($_SESSION['entrega_boletas_notice']);

try {
    $firstEntry = $db->query('SELECT MIN(ingreso) FROM personal')->fetchColumn();
    $firstYear = $firstEntry ? min(2020, (int) substr($firstEntry, 0, 4)) : 2020;
    $years = range($firstYear, (int) date('Y') + 1);
    foreach ($db->query('SELECT DISTINCT anio FROM entrega_boletas')->fetchAll(PDO::FETCH_COLUMN) as $recordedYear) {
        $years[] = (int) $recordedYear;
    }
    foreach ($db->query('SELECT DISTINCT YEAR(fecha_inicio) FROM personal_vacaciones')->fetchAll(PDO::FETCH_COLUMN) as $recordedYear) {
        $years[] = (int) $recordedYear;
    }
    $years = array_values(array_unique($years));
    rsort($years, SORT_NUMERIC);
    if (!in_array($year, $years, true)) {
        http_response_code(400);
        exit('Selecciona un año disponible.');
    }

    if ($isPost) {
        if (!$canEdit) {
            http_response_code(403);
            exit('Acceso denegado.');
        }
        if (!validCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            exit('La sesión del formulario ha caducado. Vuelve a cargar la página.');
        }
        $personValue = $_POST['personal_id'] ?? '';
        $action = $_POST['accion'] ?? 'entregas';
        if (!is_string($personValue) || !ctype_digit($personValue) || (int) $personValue < 1
            || !is_string($action) || !in_array($action, ['entregas', 'vacaciones_agregar', 'vacaciones_eliminar'], true)
        ) {
            http_response_code(400);
            exit('Revisa los datos enviados.');
        }
        $personId = (int) $personValue;
        if ($action !== 'entregas') {
            $db->beginTransaction();
            $statement = $db->prepare('SELECT ingreso, fecha_cese, archivado FROM personal WHERE id = ? FOR UPDATE');
            $statement->execute([$personId]);
            $person = $statement->fetch();
            if (!$person || (int) $person['archivado'] === 1) {
                $db->rollBack();
                http_response_code(409);
                exit('La ficha no existe o está archivada. Vuelve a cargar la página.');
            }
            if ($action === 'vacaciones_agregar') {
                $start = $_POST['fecha_inicio'] ?? null;
                $end = $_POST['fecha_fin'] ?? null;
                $days = $_POST['dias'] ?? null;
                $startDate = is_string($start) ? DateTimeImmutable::createFromFormat('!Y-m-d', $start) : false;
                $endDate = is_string($end) ? DateTimeImmutable::createFromFormat('!Y-m-d', $end) : false;
                if (!$startDate || !$endDate || $startDate->format('Y-m-d') !== $start || $endDate->format('Y-m-d') !== $end
                    || (int) $startDate->format('Y') !== $year || (int) $endDate->format('Y') !== $year
                    || $start > $end || $end > date('Y-m-d') || !$person['ingreso'] || $start < $person['ingreso']
                    || ($person['fecha_cese'] && $end > $person['fecha_cese'])
                    || !is_string($days) || preg_match('/\A[0-9]{1,3}(?:\.[0-9]{1,2})?\z/', $days) !== 1
                    || (float) $days <= 0 || (float) $days > $startDate->diff($endDate)->days + 1
                ) {
                    $db->rollBack();
                    http_response_code(400);
                    exit('Revisa las fechas y los días gozados: deben corresponder al año seleccionado, al período laboral y a un período ya concluido. Divide en dos los períodos que cruzan de año.');
                }
                $statement = $db->prepare('SELECT id FROM personal_vacaciones WHERE personal_id = ? AND fecha_inicio <= ? AND fecha_fin >= ?');
                $statement->execute([$personId, $end, $start]);
                if ($statement->fetch()) {
                    $db->rollBack();
                    http_response_code(409);
                    exit('Este período se cruza con vacaciones ya registradas. Vuelve a cargar la página y revisa las fechas.');
                }
                $statement = $db->prepare('INSERT INTO personal_vacaciones (personal_id, fecha_inicio, fecha_fin, dias) VALUES (?, ?, ?, ?)');
                $statement->execute([$personId, $start, $end, $days]);
                $noticeMessage = 'Vacaciones registradas correctamente.';
            } else {
                $movementId = $_POST['vacaciones_id'] ?? null;
                if (!is_string($movementId) || !ctype_digit($movementId) || (int) $movementId < 1) {
                    $db->rollBack();
                    http_response_code(400);
                    exit('Revisa el registro de vacaciones.');
                }
                $statement = $db->prepare('DELETE FROM personal_vacaciones WHERE id = ? AND personal_id = ? AND fecha_inicio BETWEEN ? AND ?');
                $statement->execute([(int) $movementId, $personId, sprintf('%04d-01-01', $year), sprintf('%04d-12-31', $year)]);
                if ($statement->rowCount() !== 1) {
                    $db->rollBack();
                    http_response_code(409);
                    exit('El registro de vacaciones ya no existe. Vuelve a cargar la página.');
                }
                $noticeMessage = 'Registro de vacaciones eliminado.';
            }
            $db->commit();
            $_SESSION['entrega_boletas_notice'] = $noticeMessage;
            header('Location: entrega-boletas.php?' . http_build_query(['anio' => $year, 'buscar' => $search]) . '#vacaciones', true, 303);
            exit;
        }
        $selected = $_POST['estado'] ?? null;
        $original = $_POST['original'] ?? null;
        if (!is_array($selected) || !is_array($original)) {
            http_response_code(400);
            exit('Revisa los datos de la entrega.');
        }
        foreach ($deliveryPeriods as $key => $label) {
            if (!isset($selected[$key], $original[$key]) || !is_string($selected[$key]) || !is_string($original[$key])
                || !isset($states[$selected[$key]], $states[$original[$key]])
            ) {
                http_response_code(400);
                exit('Revisa los estados de entrega.');
            }
        }
        $db->beginTransaction();
        $statement = $db->prepare('SELECT archivado FROM personal WHERE id = ? FOR UPDATE');
        $statement->execute([$personId]);
        $person = $statement->fetch();
        if (!$person || (int) $person['archivado'] === 1) {
            $db->rollBack();
            http_response_code(409);
            exit('La ficha no existe o está archivada. Vuelve a cargar la página.');
        }
        $statement = $db->prepare('SELECT periodo, estado FROM entrega_boletas WHERE personal_id = ? AND anio = ? FOR UPDATE');
        $statement->execute([$personId, $year]);
        $stored = [];
        foreach ($statement->fetchAll() as $item) {
            if (!isset($deliveryPeriods[$item['periodo']], $states[$item['estado']])) {
                throw new RuntimeException('Un estado de entrega guardado no es válido.');
            }
            $stored[$item['periodo']] = $item['estado'];
        }
        $statement = $db->prepare(
            'INSERT INTO entrega_boletas (personal_id, anio, periodo, estado) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE estado = VALUES(estado)'
        );
        foreach ($deliveryPeriods as $key => $label) {
            if ($selected[$key] === $original[$key]) {
                continue;
            }
            $current = $stored[$key] ?? 'pendiente';
            if ($current !== $original[$key] && $current !== $selected[$key]) {
                $db->rollBack();
                http_response_code(409);
                exit('Otra persona modificó estas entregas. Vuelve a cargar la página y revisa los cambios.');
            }
            $statement->execute([$personId, $year, $key, $selected[$key]]);
        }
        $db->commit();
        $_SESSION['entrega_boletas_notice'] = 'Entregas guardadas correctamente.';
        $query = http_build_query(['anio' => $year, 'buscar' => $search]);
        header('Location: entrega-boletas.php?' . $query, true, 303);
        exit;
    }

    $statement = $db->prepare(
        "SELECT id, apellido_paterno, apellido_materno, nombres, estado, archivado, ingreso, fecha_cese FROM personal
         WHERE CONCAT_WS(' ', apellido_paterno, apellido_materno, nombres) LIKE ?
         ORDER BY apellido_paterno, apellido_materno, nombres, id"
    );
    $statement->execute(['%' . $search . '%']);
    $people = $statement->fetchAll();
    $statement = $db->prepare('SELECT personal_id, periodo, estado FROM entrega_boletas WHERE anio = ?');
    $statement->execute([$year]);
    $deliveries = [];
    foreach ($statement->fetchAll() as $item) {
        if (!isset($deliveryPeriods[$item['periodo']], $states[$item['estado']])) {
            throw new RuntimeException('Un estado de entrega guardado no es válido.');
        }
        $deliveries[(int) $item['personal_id']][$item['periodo']] = $item['estado'];
    }
    $vacations = [];
    foreach ($db->query('SELECT id, personal_id, fecha_inicio, fecha_fin, dias FROM personal_vacaciones ORDER BY fecha_inicio, id')->fetchAll() as $item) {
        $vacations[(int) $item['personal_id']][] = $item;
    }
    $cutoff = min(date('Y-m-d'), sprintf('%04d-12-31', $year));
} catch (PDOException | RuntimeException $exception) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('Smart Business entrega de boletas: ' . $exception->getMessage());
    http_response_code(503);
    exit('No fue posible consultar o guardar las entregas. Contacta al administrador.');
}

portalStart('Entrega de Boletas');
?>
<div class="clients-header">
    <?php portalBrand(); ?>
    <div><h1>Entrega de Boletas</h1><p>Control anual de entrega al personal.</p></div>
</div>
<?php if ($notice !== ''): ?><p class="notice" role="status"><?= e($notice) ?></p><?php endif; ?>
<section class="card clients-card">
    <form method="get" class="payslips-filters">
        <label>Año
            <select name="anio">
                <?php foreach ($years as $availableYear): ?><option value="<?= $availableYear ?>"<?= $availableYear === $year ? ' selected' : '' ?>><?= $availableYear ?></option><?php endforeach; ?>
            </select>
        </label>
        <label class="payslips-search">Buscar trabajador
            <input name="buscar" value="<?= e($search) ?>" maxlength="100" placeholder="Buscar por nombre">
        </label>
        <button type="submit">Consultar</button>
    </form>
    <p class="muted">Selecciona los estados y guarda cada trabajador antes de editar otro; al guardar se recarga la página. Los totales de boletas y CTS cuentan por separado los estados «Entregado». Los períodos sin registrar aparecen como «Pendiente»; las fichas archivadas son de solo lectura.</p>
    <p class="muted">Desplázate horizontalmente para ver todos los períodos.</p>
    <div class="table-wrap payslips-table-wrap" tabindex="0" role="region" aria-label="Matriz de entrega de boletas, desplazamiento horizontal">
        <table class="payslips-table">
            <thead><tr><th scope="col">Trabajador</th><?php foreach ($deliveryPeriods as $label): ?><th scope="col"><?= e($label) ?></th><?php endforeach; ?><th scope="col">Total boletas</th><th scope="col">Total CTS</th><th scope="col">Estado del trabajador</th></tr></thead>
            <tbody>
            <?php foreach ($people as $person):
                $personId = (int) $person['id'];
                $name = trim($person['apellido_paterno'] . ' ' . $person['apellido_materno'] . ' ' . $person['nombres']);
                $editable = $canEdit && !(int) $person['archivado'];
                $personStates = $deliveries[$personId] ?? [];
                $total = count(array_filter(array_intersect_key($personStates, $periods), static fn (string $state): bool => $state === 'entregado'));
                $ctsTotal = count(array_filter(array_intersect_key($personStates, $ctsPeriods), static fn (string $state): bool => $state === 'entregado'));
                $formId = 'payslips-person-' . $personId;
            ?>
                <tr>
                    <th scope="row" class="payslips-person">
                        <?php if ($canViewPersonal): ?><a href="personal.php?id=<?= $personId ?>&amp;modo=ver"><?= e($name) ?></a><?php else: ?><?= e($name) ?><?php endif; ?>
                        <?php if ($editable): ?>
                            <form method="post" id="<?= e($formId) ?>">
                                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                <input type="hidden" name="anio" value="<?= $year ?>"><input type="hidden" name="buscar" value="<?= e($search) ?>"><input type="hidden" name="personal_id" value="<?= $personId ?>">
                                <?php foreach ($deliveryPeriods as $key => $label): ?><input type="hidden" name="original[<?= e($key) ?>]" value="<?= e($personStates[$key] ?? 'pendiente') ?>"><?php endforeach; ?>
                                <button type="submit" aria-label="<?= e('Guardar entregas de ' . $name) ?>">Guardar</button>
                            </form>
                        <?php else: ?><span class="payslips-readonly">Solo lectura</span><?php endif; ?>
                    </th>
                    <?php foreach ($deliveryPeriods as $key => $label): $state = $personStates[$key] ?? 'pendiente'; ?>
                        <td><select class="payslips-state payslips-state-<?= e($state) ?>" name="estado[<?= e($key) ?>]" aria-label="<?= e($name . ' · ' . $label) ?>"<?= $editable ? ' form="' . e($formId) . '"' : ' disabled' ?>>
                            <?php foreach ($states as $value => $stateLabel): ?><option value="<?= e($value) ?>"<?= $state === $value ? ' selected' : '' ?>><?= e($stateLabel) ?></option><?php endforeach; ?>
                        </select></td>
                    <?php endforeach; ?>
                    <td><?= $total ?> / <?= count($periods) ?></td>
                    <td><?= $ctsTotal ?> / <?= count($ctsPeriods) ?></td>
                    <td><?= e(ucfirst($person['estado']) . ((int) $person['archivado'] === 1 ? ' · ficha archivada' : '')) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$people): ?><tr><td colspan="<?= count($deliveryPeriods) + 4 ?>">No hay trabajadores para mostrar.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<section class="card clients-card vacations-card" id="vacaciones">
    <h2>Vacaciones</h2>
    <p class="muted">Se suman 30 días por cada aniversario de ingreso cumplido, hasta la fecha de cese si existe. El corte es el <?= e($cutoff) ?>; los días gozados del año y el saldo acumulado incluyen solo períodos concluidos hasta esa fecha. Se permiten saldos negativos.</p>
    <p class="muted"><strong>Importante:</strong> para que el saldo sea correcto, registra también todas las vacaciones gozadas desde el ingreso. Si un período cruza de año, regístralo por separado en cada año. Para ingresos del 29 de febrero, el aniversario en años no bisiestos se considera el 1 de marzo.</p>
    <?php foreach ($people as $person):
        $personId = (int) $person['id'];
        $name = trim($person['apellido_paterno'] . ' ' . $person['apellido_materno'] . ' ' . $person['nombres']);
        $editable = $canEdit && !(int) $person['archivado'];
        $personVacations = $vacations[$personId] ?? [];
        $yearVacations = [];
        $taken = 0;
        $takenYear = 0;
        $inconsistentDates = $person['ingreso'] && $person['fecha_cese'] && $person['fecha_cese'] < $person['ingreso'];
        foreach ($personVacations as $movement) {
            if ($person['ingreso'] && ($movement['fecha_inicio'] < $person['ingreso']
                || ($person['fecha_cese'] && $movement['fecha_fin'] > $person['fecha_cese']))) {
                $inconsistentDates = true;
            }
            $amount = (int) round((float) $movement['dias'] * 100);
            if ($movement['fecha_fin'] <= $cutoff) {
                $taken += $amount;
                if ((int) substr($movement['fecha_inicio'], 0, 4) === $year) {
                    $takenYear += $amount;
                }
            }
            if ((int) substr($movement['fecha_inicio'], 0, 4) === $year) {
                $yearVacations[] = $movement;
            }
        }
        $endOfService = $person['fecha_cese'] ? min($cutoff, $person['fecha_cese']) : $cutoff;
        $earned = $person['ingreso'] ? diasVacacionesGanados($person['ingreso'], $person['fecha_cese'], $cutoff) * 100 : 0;
        $firstDate = $person['ingreso'] ? max($person['ingreso'], sprintf('%04d-01-01', $year)) : '';
        $lastDate = min($endOfService, sprintf('%04d-12-31', $year));
    ?>
    <article class="vacations-person">
        <h3><?= e($name) ?><?php if ((int) $person['archivado'] === 1): ?> <small>· ficha archivada</small><?php endif; ?></h3>
        <?php if (!$person['ingreso']): ?>
            <p class="muted">Falta la fecha de ingreso en la ficha de Personal; no se puede calcular el saldo ni registrar vacaciones.</p>
        <?php else: ?>
            <p class="muted">Ingreso: <?= e($person['ingreso']) ?><?php if ($person['fecha_cese']): ?> · Cese: <?= e($person['fecha_cese']) ?><?php endif; ?></p>
            <?php if ($inconsistentDates): ?><p role="alert">Revisa las fechas de ingreso, cese y vacaciones registradas: no coinciden con el período laboral. El saldo mostrado podría ser incorrecto.</p><?php endif; ?>
            <div class="vacations-summary">
                <div><span>Ganados acumulados</span><strong><?= number_format($earned / 100, 2, '.', '') ?> días</strong></div>
                <div><span>Gozados en <?= $year ?></span><strong><?= number_format($takenYear / 100, 2, '.', '') ?> días</strong></div>
                <div><span>Gozados acumulados</span><strong><?= number_format($taken / 100, 2, '.', '') ?> días</strong></div>
                <div><span>Pendientes acumulados</span><strong><?= number_format(($earned - $taken) / 100, 2, '.', '') ?> días</strong></div>
            </div>
        <?php endif; ?>
        <details>
            <summary>Ver y registrar períodos de <?= $year ?> (<?= count($yearVacations) ?>)</summary>
            <?php if ($yearVacations): ?>
                <div class="table-wrap">
                    <table class="vacations-table">
                        <thead><tr><th>Desde</th><th>Hasta</th><th>Días gozados</th><?php if ($editable): ?><th>Acción</th><?php endif; ?></tr></thead>
                        <tbody>
                        <?php foreach ($yearVacations as $movement): ?>
                            <tr><td><?= e($movement['fecha_inicio']) ?></td><td><?= e($movement['fecha_fin']) ?></td><td><?= e($movement['dias']) ?></td>
                            <?php if ($editable): ?><td><form method="post" class="vacations-delete">
                                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                <input type="hidden" name="anio" value="<?= $year ?>"><input type="hidden" name="buscar" value="<?= e($search) ?>">
                                <input type="hidden" name="personal_id" value="<?= $personId ?>"><input type="hidden" name="accion" value="vacaciones_eliminar"><input type="hidden" name="vacaciones_id" value="<?= (int) $movement['id'] ?>">
                                <button type="submit">Eliminar</button>
                            </form></td><?php endif; ?></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?><p class="muted">No hay períodos registrados en este año.</p><?php endif; ?>
            <?php if ($editable && $firstDate !== '' && $firstDate <= $lastDate): ?>
                <form method="post" class="vacations-form">
                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                    <input type="hidden" name="anio" value="<?= $year ?>"><input type="hidden" name="buscar" value="<?= e($search) ?>">
                    <input type="hidden" name="personal_id" value="<?= $personId ?>"><input type="hidden" name="accion" value="vacaciones_agregar">
                    <label>Desde <input type="date" name="fecha_inicio" min="<?= e($firstDate) ?>" max="<?= e($lastDate) ?>" required></label>
                    <label>Hasta <input type="date" name="fecha_fin" min="<?= e($firstDate) ?>" max="<?= e($lastDate) ?>" required></label>
                    <label>Días gozados <input type="number" name="dias" min="0.01" max="366" step="0.01" required></label>
                    <button type="submit">Registrar vacaciones</button>
                </form>
            <?php elseif (!$editable): ?><p class="muted">Solo lectura.</p>
            <?php else: ?><p class="muted">No hay fechas disponibles para registrar en este año.</p><?php endif; ?>
        </details>
    </article>
    <?php endforeach; ?>
    <?php if (!$people): ?><p class="muted">No hay trabajadores para mostrar.</p><?php endif; ?>
</section>
<?php portalEnd(); ?>
