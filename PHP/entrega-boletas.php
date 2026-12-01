<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';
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
    $years = range(2020, (int) date('Y') + 1);
    foreach ($db->query('SELECT DISTINCT anio FROM entrega_boletas')->fetchAll(PDO::FETCH_COLUMN) as $recordedYear) {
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
        $selected = $_POST['estado'] ?? null;
        $original = $_POST['original'] ?? null;
        if (!is_string($personValue) || !ctype_digit($personValue) || (int) $personValue < 1
            || !is_array($selected) || !is_array($original)
        ) {
            http_response_code(400);
            exit('Revisa los datos de la entrega.');
        }
        foreach ($periods as $key => $label) {
            if (!isset($selected[$key], $original[$key]) || !is_string($selected[$key]) || !is_string($original[$key])
                || !isset($states[$selected[$key]], $states[$original[$key]])
            ) {
                http_response_code(400);
                exit('Revisa los estados de entrega.');
            }
        }
        $personId = (int) $personValue;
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
            if (!isset($periods[$item['periodo']], $states[$item['estado']])) {
                throw new RuntimeException('Un estado de entrega guardado no es válido.');
            }
            $stored[$item['periodo']] = $item['estado'];
        }
        $statement = $db->prepare(
            'INSERT INTO entrega_boletas (personal_id, anio, periodo, estado) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE estado = VALUES(estado)'
        );
        foreach ($periods as $key => $label) {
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
        "SELECT id, apellido_paterno, apellido_materno, nombres, estado, archivado FROM personal
         WHERE CONCAT_WS(' ', apellido_paterno, apellido_materno, nombres) LIKE ?
         ORDER BY apellido_paterno, apellido_materno, nombres, id"
    );
    $statement->execute(['%' . $search . '%']);
    $people = $statement->fetchAll();
    $statement = $db->prepare('SELECT personal_id, periodo, estado FROM entrega_boletas WHERE anio = ?');
    $statement->execute([$year]);
    $deliveries = [];
    foreach ($statement->fetchAll() as $item) {
        if (!isset($periods[$item['periodo']], $states[$item['estado']])) {
            throw new RuntimeException('Un estado de entrega guardado no es válido.');
        }
        $deliveries[(int) $item['personal_id']][$item['periodo']] = $item['estado'];
    }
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
    <p class="muted">Selecciona los estados y guarda cada trabajador antes de editar otro; al guardar se recarga la página. El total cuenta solo las entregas marcadas como «Entregado». Los períodos sin registrar aparecen como «Pendiente»; las fichas archivadas son de solo lectura.</p>
    <p class="muted">Desplázate horizontalmente para ver todos los períodos.</p>
    <div class="table-wrap payslips-table-wrap" tabindex="0" role="region" aria-label="Matriz de entrega de boletas, desplazamiento horizontal">
        <table class="payslips-table">
            <thead><tr><th scope="col">Trabajador</th><?php foreach ($periods as $label): ?><th scope="col"><?= e($label) ?></th><?php endforeach; ?><th scope="col">Total</th><th scope="col">Estado del trabajador</th></tr></thead>
            <tbody>
            <?php foreach ($people as $person):
                $personId = (int) $person['id'];
                $name = trim($person['apellido_paterno'] . ' ' . $person['apellido_materno'] . ' ' . $person['nombres']);
                $editable = $canEdit && !(int) $person['archivado'];
                $personStates = $deliveries[$personId] ?? [];
                $total = count(array_filter($personStates, static fn (string $state): bool => $state === 'entregado'));
                $formId = 'payslips-person-' . $personId;
            ?>
                <tr>
                    <th scope="row" class="payslips-person">
                        <?php if ($canViewPersonal): ?><a href="personal.php?id=<?= $personId ?>&amp;modo=ver"><?= e($name) ?></a><?php else: ?><?= e($name) ?><?php endif; ?>
                        <?php if ($editable): ?>
                            <form method="post" id="<?= e($formId) ?>">
                                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                <input type="hidden" name="anio" value="<?= $year ?>"><input type="hidden" name="buscar" value="<?= e($search) ?>"><input type="hidden" name="personal_id" value="<?= $personId ?>">
                                <?php foreach ($periods as $key => $label): ?><input type="hidden" name="original[<?= e($key) ?>]" value="<?= e($personStates[$key] ?? 'pendiente') ?>"><?php endforeach; ?>
                                <button type="submit" aria-label="<?= e('Guardar entregas de ' . $name) ?>">Guardar</button>
                            </form>
                        <?php else: ?><span class="payslips-readonly">Solo lectura</span><?php endif; ?>
                    </th>
                    <?php foreach ($periods as $key => $label): $state = $personStates[$key] ?? 'pendiente'; ?>
                        <td><select class="payslips-state payslips-state-<?= e($state) ?>" name="estado[<?= e($key) ?>]" aria-label="<?= e($name . ' · ' . $label) ?>"<?= $editable ? ' form="' . e($formId) . '"' : ' disabled' ?>>
                            <?php foreach ($states as $value => $stateLabel): ?><option value="<?= e($value) ?>"<?= $state === $value ? ' selected' : '' ?>><?= e($stateLabel) ?></option><?php endforeach; ?>
                        </select></td>
                    <?php endforeach; ?>
                    <td><?= $total ?> / <?= count($periods) ?></td>
                    <td><?= e(ucfirst($person['estado']) . ((int) $person['archivado'] === 1 ? ' · ficha archivada' : '')) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$people): ?><tr><td colspan="<?= count($periods) + 3 ?>">No hay trabajadores para mostrar.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php portalEnd(); ?>
