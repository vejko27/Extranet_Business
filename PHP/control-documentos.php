<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/vencimientos.php';
require __DIR__ . '/personal-checklist.php';

$canViewPersonal = puede('Recursos Humanos', 'ver');
if (!$canViewPersonal && !puede('Control de documentos', 'ver')) {
    http_response_code(403);
    exit('Acceso denegado.');
}
header('Cache-Control: no-store, private');

$searchValue = $_GET['buscar'] ?? '';
$order = $_GET['orden'] ?? '';
$color = $_GET['color'] ?? '1';
if (!is_string($searchValue) || mb_strlen($searchValue, 'UTF-8') > 100
    || !is_string($order) || !in_array($order, ['', 'vencimiento'], true)
    || !is_string($color) || !in_array($color, ['0', '1'], true)
) {
    http_response_code(400);
    exit('Revisa el texto de búsqueda o las opciones.');
}
$search = trim($searchValue);
$today = new DateTimeImmutable('today');
$counts = ['vigente' => 0, 'por-vencer' => 0, 'vencido' => 0, 'pendiente' => 0, 'no-recibido' => 0, 'no-vence' => 0];
$rows = [];

try {
    $people = $db->query(
        "SELECT id, apellido_paterno, apellido_materno, nombres, dni, carnet_extranjeria, pasaporte, estado, archivado,
                JSON_VALID(datos) AS datos_validos,
                JSON_UNQUOTE(JSON_EXTRACT(datos, '$.campos.vencimiento_documento')) AS vencimiento_identidad
         FROM personal ORDER BY apellido_paterno, apellido_materno, nombres, id"
    )->fetchAll();
    $documents = $db->query(
        'SELECT id, personal_id, nombre, clase_documento, vencimiento FROM personal_documentos ORDER BY creado_en DESC, id DESC'
    )->fetchAll();
    $checklistEntries = $db->query(
        'SELECT personal_id, documento, recibido, vencimiento FROM personal_documentos_checklist'
    )->fetchAll();
    $byPerson = [];
    foreach ($documents as $document) {
        $byPerson[(int) $document['personal_id']][] = $document;
    }
    $checklistByPerson = [];
    foreach ($checklistEntries as $entry) {
        $checklistByPerson[(int) $entry['personal_id']][$entry['documento']] = $entry;
    }

    foreach ($people as $person) {
        if ((int) $person['datos_validos'] !== 1 || ($person['vencimiento_identidad'] !== null && !is_string($person['vencimiento_identidad']))) {
            throw new RuntimeException('Los datos de identidad no tienen el formato esperado.');
        }
        $name = trim($person['apellido_paterno'] . ' ' . $person['apellido_materno'] . ', ' . $person['nombres']);
        $identifiers = [];
        foreach (['dni' => 'DNI', 'carnet_extranjeria' => 'Carnet de extranjería', 'pasaporte' => 'Pasaporte'] as $key => $label) {
            if ($person[$key] !== '') {
                $identifiers[] = $label . ': ' . $person[$key];
            }
        }
        $items = [[
            'type' => 'Identidad',
            'description' => $identifiers ? implode(' · ', $identifiers) : 'Sin documento de identidad',
            'expiry' => $person['vencimiento_identidad'] ?? '',
            'document_id' => null,
            'checklist' => null,
        ]];
        foreach ($byPerson[(int) $person['id']] ?? [] as $document) {
            $items[] = [
                'type' => $document['clase_documento'] !== '' ? $document['clase_documento'] : 'Adjunto sin tipo',
                'description' => $document['nombre'],
                'expiry' => $document['vencimiento'] ?? '',
                'document_id' => (int) $document['id'],
                'checklist' => null,
            ];
        }
        foreach ($documentChecklist as $key => $definition) {
            $entry = $checklistByPerson[(int) $person['id']][$key] ?? [];
            $items[] = [
                'type' => 'Lista: ' . $definition[0],
                'description' => $definition[1],
                'expiry' => $entry['vencimiento'] ?? '',
                'document_id' => null,
                'checklist' => ['received' => (bool) ($entry['recibido'] ?? false), 'never_expires' => $definition[2]],
            ];
        }
        foreach ($items as $item) {
            $searchText = $name . ' ' . implode(' ', $identifiers) . ' ' . $item['type'] . ' ' . $item['description'];
            if ($search !== '' && mb_stripos($searchText, $search, 0, 'UTF-8') === false) {
                continue;
            }
            [$status, $label, $days] = $item['checklist'] !== null
                ? estadoDocumentoChecklist($item['checklist']['received'], $item['checklist']['never_expires'], $item['expiry'], $today)
                : estadoVencimiento($item['expiry'], $today);
            $counts[$status]++;
            $rows[] = ['person' => $person, 'name' => $name, 'item' => $item, 'status' => $status, 'label' => $label, 'days' => $days];
        }
    }
    if ($order === 'vencimiento') {
        usort($rows, static function (array $a, array $b): int {
            $rank = static fn (?int $days): int => $days === null ? 2 : ($days > 0 ? 0 : 1);
            return ($rank($a['days']) <=> $rank($b['days']))
                ?: (($a['days'] ?? 0) <=> ($b['days'] ?? 0))
                ?: strcmp($a['name'], $b['name'])
                ?: strcmp($a['item']['description'], $b['item']['description']);
        });
    }
    $groups = [];
    foreach ($rows as $row) {
        $personId = (int) $row['person']['id'];
        $groups[$personId][] = $row;
    }
} catch (PDOException | RuntimeException $exception) {
    error_log('Smart Business control de documentos: ' . $exception->getMessage());
    http_response_code(503);
    exit('No fue posible consultar el control de documentos. Contacta al administrador.');
}

portalStart('Control de documentos');
?>
<div class="clients-header">
    <?php portalBrand(); ?>
    <div><h1>Control de documentos</h1><p>Seguimiento de documentos de identidad y archivos registrados en Personal.</p></div>
</div>
<div class="contracts-summary" aria-label="Resumen de vencimientos">
    <div class="contracts-summary-title">Estados</div>
    <div class="contracts-summary-vigente"><strong>7 o más días</strong><span>Vigente · <?= $counts['vigente'] ?></span></div>
    <div class="contracts-summary-por-vencer"><strong>1 a 6 días</strong><span>Por vencer · <?= $counts['por-vencer'] ?></span></div>
    <div class="contracts-summary-vencido"><strong>0 o menos días</strong><span>Vencido · <?= $counts['vencido'] ?></span></div>
    <div class="contracts-summary-pendiente"><strong>Fecha pendiente</strong><span>Sin vencimiento registrado · <?= $counts['pendiente'] ?></span></div>
    <div class="contracts-summary-pendiente"><strong>No marcado</strong><span>Lista de documentos · <?= $counts['no-recibido'] ?></span></div>
    <div class="contracts-summary-pendiente"><strong>No vence</strong><span>Lista de documentos · <?= $counts['no-vence'] ?></span></div>
</div>
<section class="card clients-card contracts-card">
    <form method="get" class="contracts-search">
        <label class="sr-only" for="documents-query">Buscar por trabajador, identidad, tipo o archivo</label>
        <input id="documents-query" name="buscar" value="<?= e($search) ?>" maxlength="100" placeholder="Buscar por trabajador, identidad, tipo o archivo">
        <?php if ($order !== ''): ?><input type="hidden" name="orden" value="<?= e($order) ?>"><?php endif; ?>
        <?php if ($color === '0'): ?><input type="hidden" name="color" value="0"><?php endif; ?>
        <button type="submit">Buscar</button>
        <?php if ($search !== ''): ?><a class="button button-secondary" href="control-documentos.php">Limpiar</a><?php endif; ?>
    </form>
    <div class="contracts-actions">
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
    <p class="muted">Mostrando <?= count($rows) ?> registro(s), agrupados por trabajador.<?php if ($order === 'vencimiento'): ?> Los trabajadores se ordenan por su próximo vencimiento entre los resultados.<?php endif; ?> La lista de documentos se marca manualmente y sus fechas son independientes de los adjuntos. El vencimiento de identidad es el único registrado en la ficha y se muestra para todos sus documentos de identidad en conjunto. Las fechas vacías quedan pendientes.</p>
    <?php foreach ($groups as $group): $person = $group[0]['person']; $name = $group[0]['name']; ?>
    <section class="documents-person" aria-label="<?= e('Documentos de ' . $name) ?>">
        <h2 class="documents-person-heading"><?= e($name) ?><?php if ($person['estado'] !== 'activo' || (int) $person['archivado'] === 1): ?><small><?= e(ucfirst($person['estado']) . ((int) $person['archivado'] === 1 ? ' · ficha archivada' : '')) ?></small><?php endif; ?></h2>
    <div class="table-wrap">
        <table class="users-table contracts-table documents-table<?= $color === '1' ? ' contracts-table-colored' : '' ?>">
            <caption class="sr-only"><?= e('Documentos de ' . $name) ?></caption>
            <colgroup><col class="documents-col-person"><col class="documents-col-type"><col class="documents-col-file"><col class="documents-col-date"><col class="documents-col-days"><col class="documents-col-status"><col class="documents-col-action"></colgroup>
            <thead><tr><th scope="col">Trabajador</th><th scope="col">Tipo</th><th scope="col">Documento o archivo</th><th scope="col">Vencimiento</th><th scope="col">Días disponibles</th><th scope="col">Estado</th><th scope="col">Archivo</th></tr></thead>
            <tbody>
            <?php foreach ($group as $index => $row): $item = $row['item']; ?>
                <tr class="contracts-row-<?= e($row['status']) ?>">
                    <?php if ($index === 0): ?><th scope="rowgroup" rowspan="<?= count($group) ?>" class="documents-person-cell"><?= e($name) ?><?php if ($person['estado'] !== 'activo' || (int) $person['archivado'] === 1): ?><small><?= e(ucfirst($person['estado']) . ((int) $person['archivado'] === 1 ? ' · ficha archivada' : '')) ?></small><?php endif; ?></th><?php endif; ?>
                    <td data-label="Tipo"><?= e($item['type']) ?></td>
                    <td data-label="Documento o archivo"><?= e($item['description']) ?></td>
                    <td data-label="Vencimiento"><?= $item['expiry'] !== '' ? e((new DateTimeImmutable($item['expiry']))->format('d/m/Y')) : '—' ?></td>
                    <td data-label="Días disponibles"><?= $row['days'] !== null ? $row['days'] : '—' ?></td>
                    <td data-label="Estado"><strong><?= e($row['label']) ?></strong></td>
                    <td data-label="Archivo"><?php if ($item['document_id'] !== null): ?><a href="personal-documentos.php?id=<?= (int) $person['id'] ?>&amp;documento=<?= $item['document_id'] ?>&amp;vista=1" target="_blank" rel="noopener noreferrer">Visualizar</a> · <a href="personal-documentos.php?id=<?= (int) $person['id'] ?>&amp;documento=<?= $item['document_id'] ?>">Descargar</a><?php else: ?>—<?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    </section>
    <?php endforeach; ?>
    <?php if (!$groups): ?><p>No hay registros para mostrar.</p><?php endif; ?>
</section>
<?php portalEnd(); ?>
