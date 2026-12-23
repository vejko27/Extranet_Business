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

function clientDashboardData(array $clients, ?int $year, DateTimeImmutable $reference): array
{
    $selectedClients = $year === null
        ? $clients
        : array_values(array_filter(
            $clients,
            static fn (array $client): bool => $client['fecha_registro'] !== null
                && substr((string) $client['fecha_registro'], 0, 4) === (string) $year
        ));
    $statuses = ['homologado' => 0, 'pendiente' => 0, 'sin_indicar' => 0];
    $types = ['nacional' => 0, 'exterior' => 0, 'sin_indicar' => 0];
    $datedClients = 0;

    foreach ($selectedClients as $client) {
        $state = (string) ($client['estado'] ?? '');
        $statuses[$state === 'homologado' || $state === 'pendiente' ? $state : 'sin_indicar']++;
        $type = (string) ($client['tipo'] ?? '');
        $types[$type === 'nacional' || $type === 'exterior' ? $type : 'sin_indicar']++;
        if (!empty($client['fecha_registro'])) {
            $datedClients++;
        }
    }

    $months = [];
    $monthStart = $year === null
        ? $reference->modify('first day of this month')->modify('-11 months')
        : (new DateTimeImmutable())->setDate($year, 1, 1)->setTime(0, 0);
    for ($index = 0; $index < 12; $index++) {
        $date = $monthStart->modify('+' . $index . ' months');
        $months[$date->format('Y-m')] = [
            'key' => $date->format('Y-m'),
            'month_number' => (int) $date->format('n'),
            'new' => 0,
            'accumulated' => 0,
        ];
    }

    $accumulated = 0;
    $firstMonth = array_key_first($months);
    foreach ($selectedClients as $client) {
        $registeredAt = isset($client['fecha_registro']) ? (string) $client['fecha_registro'] : '';
        $monthKey = substr($registeredAt, 0, 7);
        if (isset($months[$monthKey])) {
            $months[$monthKey]['new']++;
        } elseif ($year === null && $firstMonth !== null && $registeredAt !== '' && $monthKey < $firstMonth) {
            $accumulated++;
        }
    }
    foreach ($months as &$month) {
        $accumulated += $month['new'];
        $month['accumulated'] = $accumulated;
    }
    unset($month);

    return [
        'total' => count($selectedClients),
        'statuses' => $statuses,
        'types' => $types,
        'months' => array_values($months),
        'dated_clients' => $datedClients,
        'without_date' => count($selectedClients) - $datedClients,
    ];
}
