<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../database.php';
require __DIR__ . '/funciones.php';

$dryRun = in_array('--dry-run', $argv, true);
$alertId = null;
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

    $insert = $db->prepare('INSERT IGNORE INTO cobranzas_alertas_email
        (semana_inicio, clientes, documentos, destinatarios) VALUES (?, ?, ?, ?)');
    $insert->execute([
        $weekStart->format('Y-m-d'),
        $clientCount,
        $documentCount,
        implode(',', $config['recipient_emails']),
    ]);
    if ($insert->rowCount() === 0) {
        echo '[' . $today->format('Y-m-d H:i:s') . "] La alerta de esta semana ya fue procesada.\n";
        exit(0);
    }
    $alertId = (int) $db->lastInsertId();

    if (!$clients) {
        echo '[' . $today->format('Y-m-d H:i:s') . "] No hay clientes vencidos; la semana quedó registrada sin envío.\n";
        exit(0);
    }

    enviarCorreoAlertasCobranzas($config, $mail['subject'], $mail['html']);
    $update = $db->prepare('UPDATE cobranzas_alertas_email SET enviado = 1, enviado_en = NOW() WHERE id = ?');
    $update->execute([$alertId]);
    echo '[' . $today->format('Y-m-d H:i:s') . '] Alerta enviada a '
        . implode(', ', $config['recipient_emails']) . " con $clientCount cliente(s) vencido(s).\n";
} catch (Throwable $exception) {
    if ($db instanceof PDO && $alertId !== null) {
        try {
            $delete = $db->prepare('DELETE FROM cobranzas_alertas_email WHERE id = ? AND enviado = 0');
            $delete->execute([$alertId]);
        } catch (Throwable $cleanupException) {
            error_log('Smart Business alertas de Cobranzas, limpieza: ' . $cleanupException->getMessage());
        }
    }
    error_log('Smart Business alertas de Cobranzas: ' . $exception->getMessage());
    fwrite(STDERR, "No se pudo completar la alerta semanal de Cobranzas: {$exception->getMessage()}\n");
    exit(1);
}
