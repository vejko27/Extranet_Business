<?php
declare(strict_types=1);

$types = ['' => 'Sin indicar', 'nacional' => 'Nacional', 'exterior' => 'Exterior'];
$certificates = ['' => 'Sin indicar', 'OEA' => 'OEA', 'BASC' => 'BASC', 'ISO 2800' => 'ISO 2800', 'No-Tiene' => 'No-Tiene'];
$answers = ['' => 'Sin indicar', 'si' => 'Sí', 'no' => 'No', 'no_aplica' => 'No aplica'];
$statuses = ['' => 'Sin indicar', 'pendiente' => 'Pendiente', 'homologado' => 'Homologado'];
$pendingReasons = [
    '' => 'Seleccionar motivo',
    'Falta de respuesta' => 'Falta de respuesta',
    'Falta documentación' => 'Falta documentación',
    'Falta contacto' => 'Falta contacto',
];

function permisosClientes(): array
{
    $comercial = puede('Clientes', 'ver');
    return [
        'ver' => $comercial || puede('Operativos', 'ver'),
        'crear' => $comercial && puede('Clientes', 'crear'),
        'editar' => $comercial && puede('Clientes', 'editar'),
        'eliminar' => $comercial && puede('Clientes', 'eliminar'),
    ];
}

function clientDuplicate(PDO $db, array $values, ?array $editing): ?array
{
    $checkName = !$editing || $values['razon_social'] !== $editing['razon_social'];
    $checkRuc = $values['ruc'] !== '' && (!$editing || $values['ruc'] !== $editing['ruc']);
    $statement = $db->prepare(
        'SELECT archivado FROM clientes
         WHERE id <> :id AND ((:check_name = 1 AND TRIM(razon_social) = :razon_social)
             OR (:check_ruc = 1 AND TRIM(ruc) = :ruc))
         ORDER BY archivado, id LIMIT 1'
    );
    $statement->execute([
        'id' => $editing ? (int) $editing['id'] : 0,
        'check_name' => (int) $checkName,
        'razon_social' => $values['razon_social'],
        'check_ruc' => (int) $checkRuc,
        'ruc' => $values['ruc'],
    ]);
    $duplicate = $statement->fetch();
    return $duplicate === false ? null : $duplicate;
}

function clientBadge(string $value, array $options): void
{
    if ($value === '') {
        echo '—';
        return;
    }
    $class = match ($value) {
        'si', 'homologado' => 'clients-badge-positive',
        'no', 'pendiente' => 'clients-badge-negative',
        'no_aplica' => 'clients-badge-neutral',
        default => '',
    };
    echo '<span class="clients-badge ' . $class . '">' . e($options[$value] ?? $value) . '</span>';
}
