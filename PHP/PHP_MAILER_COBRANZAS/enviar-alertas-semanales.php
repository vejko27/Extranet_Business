<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../database.php';
require __DIR__ . '/funciones.php';

$dryRun = in_array('--dry-run', $argv, true);
$db = null;

try {
    $config = configuracionAlertasCobranzas();
    date_default_timezone_set($config['time_zone']);
    $today = new DateTimeImmutable('today');
    $weekStart = $today->modify('monday this week');
    $db = database();
    $load = $db->query('SELECT id, archivo, desde, hasta FROM cobranzas_importaciones ORDER BY id DESC LIMIT 1')->fetch();
    if (!$load) {
        echo '[' . $today->format('Y-m-d H:i:s') . "] Sin cargas de Cobranzas; no se envió alerta.\n";
        exit(0);
    }

    $clients = clientesVencidosAlertasCobranzas($db, (int) $load['id']);
    $clientCount = count(array_unique(array_column($clients, 'cliente_codigo')));
    $documentCount = array_sum(array_map(static fn(array $client): int => (int) $client['documentos'], $clients));
    $mail = crearCorreoAlertasCobranzas($clients, $today, $load);
    if ($dryRun) {
        echo "Simulación semanal de Cobranzas\n";
        echo "Carga: {$load['archivo']}\n";
        echo 'Semana: ' . $weekStart->format('Y-m-d') . "\n";
        echo 'Destinatarios: ' . implode(', ', $config['recipient_emails']) . "\n";
        echo "Clientes vencidos: $clientCount\n";
        echo "Documentos vencidos: $documentCount\n";
        echo $clients ? $mail['text'] . "\n" : "No hay clientes vencidos; no se enviaría correo.\n";
        exit(0);
    }

    $result = procesarAlertaSemanalCobranzas($db, $config, $today);
    if ($result['estado'] === 'sin_carga') {
        echo '[' . $today->format('Y-m-d H:i:s') . "] Sin cargas de Cobranzas; no se envió alerta.\n";
        exit(0);
    }
    if ($result['estado'] === 'procesado') {
        echo '[' . $today->format('Y-m-d H:i:s') . "] La alerta de esta semana ya fue procesada.\n";
        exit(0);
    }
    if ($result['estado'] === 'sin_clientes') {
        echo '[' . $today->format('Y-m-d H:i:s') . "] No hay clientes vencidos; la semana quedó registrada sin envío.\n";
        exit(0);
    }
    echo '[' . $today->format('Y-m-d H:i:s') . '] Alerta enviada a '
        . implode(', ', $config['recipient_emails']) . " con {$result['clientes']} cliente(s) vencido(s).\n";
} catch (Throwable $exception) {
    error_log('Smart Business alertas de Cobranzas: ' . $exception->getMessage());
    fwrite(STDERR, "No se pudo completar la alerta semanal de Cobranzas: {$exception->getMessage()}\n");
    exit(1);
}
