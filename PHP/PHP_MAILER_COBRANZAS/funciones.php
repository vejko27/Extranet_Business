<?php
declare(strict_types=1);

function configuracionAlertasCobranzas(): array
{
    $path = getenv('SMART_BUSINESS_COLLECTIONS_MAIL_CONFIG');
    if (!is_string($path) || $path === '') {
        $home = getenv('HOME');
        if (PHP_OS_FAMILY === 'Windows') {
            $path = 'C:/xampp/private/Extranet_Business/Cobranzas/Cobranzas_Alertas_Extranet_Business_2026.php';
        } else {
            $systemPath = '/etc/smart-business/Cobranzas_Alertas_Extranet_Business_2026.php';
            $userPath = is_string($home) && $home !== ''
                ? rtrim($home, '/') . '/.config/smart-business/Cobranzas_Alertas_Extranet_Business_2026.php'
                : '/home/vcanova/.config/smart-business/Cobranzas_Alertas_Extranet_Business_2026.php';
            $path = is_file($systemPath) ? $systemPath : $userPath;
        }
    }
    if (!is_file($path)) {
        throw new RuntimeException('Falta el archivo privado de configuración del correo de Cobranzas.');
    }

    $config = require $path;
    if (!is_array($config)) {
        throw new RuntimeException('La configuración privada del correo de Cobranzas no es válida.');
    }
    foreach (['tenant_id', 'client_id', 'client_secret', 'sender_email'] as $key) {
        if (!is_string($config[$key] ?? null) || trim($config[$key]) === '') {
            throw new RuntimeException("Falta la opción $key en la configuración del correo de Cobranzas.");
        }
    }
    if (!filter_var($config['sender_email'], FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('El remitente del correo de Cobranzas no es válido.');
    }

    $recipients = $config['recipient_emails'] ?? $config['sender_email'];
    if (is_string($recipients)) {
        $recipients = [$recipients];
    }
    if (!is_array($recipients) || !$recipients) {
        throw new RuntimeException('Debes configurar al menos un destinatario para las alertas de Cobranzas.');
    }
    $recipients = array_values(array_unique(array_map(static function (mixed $recipient): string {
        if (!is_string($recipient) || !filter_var(trim($recipient), FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('La lista de destinatarios contiene un correo no válido.');
        }
        return trim($recipient);
    }, $recipients)));

    return [
        'tenant_id' => trim($config['tenant_id']),
        'client_id' => trim($config['client_id']),
        'client_secret' => $config['client_secret'],
        'sender_email' => trim($config['sender_email']),
        'recipient_emails' => $recipients,
        'time_zone' => is_string($config['time_zone'] ?? null) && trim($config['time_zone']) !== ''
            ? trim($config['time_zone'])
            : 'America/Lima',
    ];
}

function clientesVencidosAlertasCobranzas(PDO $db, int $loadId): array
{
    $statement = $db->prepare("SELECT cliente_codigo, MIN(cliente_nombre) AS cliente_nombre,
        MIN(vencimiento_documento) AS vencimiento_mas_antiguo,
        MAX(DATEDIFF(CURDATE(), vencimiento_documento)) AS dias_vencido,
        COUNT(DISTINCT documento) AS documentos,
        COALESCE(SUM(CASE WHEN saldo_pen > 0 THEN saldo_pen ELSE 0 END), 0) AS deuda_pen,
        COALESCE(SUM(CASE WHEN saldo_usd > 0 THEN saldo_usd ELSE 0 END), 0) AS deuda_usd
        FROM cobranzas_documentos d
        WHERE importacion_id = ?
            AND vencimiento_documento < CURDATE()
            AND (saldo_pen > 0 OR saldo_usd > 0)
            AND NOT EXISTS (
                SELECT 1 FROM cobranzas_estados_pago ep
                WHERE ep.cliente_codigo = d.cliente_codigo
                    AND ep.documento = d.documento
                    AND ep.estado_pago = 'Pagado'
            )
        GROUP BY cliente_codigo
        HAVING deuda_pen > 0 OR deuda_usd > 0
        ORDER BY dias_vencido DESC, cliente_nombre, cliente_codigo");
    $statement->execute([$loadId]);
    return $statement->fetchAll();
}

function crearCorreoAlertasCobranzas(array $clients, DateTimeImmutable $date, array $load): array
{
    $formattedDate = $date->format('d/m/Y');
    $totalPen = array_sum(array_map(static fn(array $client): float => (float) $client['deuda_pen'], $clients));
    $totalUsd = array_sum(array_map(static fn(array $client): float => (float) $client['deuda_usd'], $clients));
    $documentCount = array_sum(array_map(static fn(array $client): int => (int) $client['documentos'], $clients));
    $escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $rows = '';
    foreach ($clients as $client) {
        $rows .= '<tr>'
            . '<td>' . $escape($client['cliente_nombre']) . '<br><small>' . $escape($client['cliente_codigo']) . '</small></td>'
            . '<td style="text-align:center">' . (int) $client['documentos'] . '</td>'
            . '<td>' . (int) $client['dias_vencido'] . ' días<br><small>Desde ' . $escape((new DateTimeImmutable($client['vencimiento_mas_antiguo']))->format('d/m/Y')) . '</small></td>'
            . '<td style="white-space:nowrap;text-align:right">S/ ' . number_format((float) $client['deuda_pen'], 2, '.', ',') . '</td>'
            . '<td style="white-space:nowrap;text-align:right">US$ ' . number_format((float) $client['deuda_usd'], 2, '.', ',') . '</td>'
            . '</tr>';
    }

    $subject = "Recordatorio semanal de Cobranzas vencidas - $formattedDate";
    $html = '<!doctype html><html lang="es"><head><meta charset="UTF-8"></head><body style="margin:0;background:#f3f6f7;color:#203d48;font-family:Arial,sans-serif">'
        . '<div style="max-width:900px;margin:auto;padding:24px">'
        . '<div style="padding:24px;border:1px solid #d5e0e3;border-radius:10px;background:#fff">'
        . '<h1 style="margin:0 0 8px;color:#00394a;font-size:24px">Cobranzas con documentos vencidos</h1>'
        . '<p style="margin:0 0 18px;color:#536a73">Recordatorio semanal generado el ' . $formattedDate . '.</p>'
        . '<p><strong>' . count($clients) . '</strong> clientes · <strong>' . $documentCount . '</strong> documentos · '
        . '<strong>S/ ' . number_format($totalPen, 2, '.', ',') . '</strong> · '
        . '<strong>US$ ' . number_format($totalUsd, 2, '.', ',') . '</strong></p>'
        . '<p style="color:#63747b;font-size:13px">Carga considerada: ' . $escape($load['archivo'])
        . ' (reporte del ' . $escape((new DateTimeImmutable($load['desde']))->format('d/m/Y'))
        . ' al ' . $escape((new DateTimeImmutable($load['hasta']))->format('d/m/Y')) . ').</p>'
        . '<table style="width:100%;border-collapse:collapse;font-size:13px">'
        . '<thead><tr style="background:#006d88;color:#fff">'
        . '<th style="padding:10px;text-align:left">Cliente</th>'
        . '<th style="padding:10px">Documentos</th>'
        . '<th style="padding:10px;text-align:left">Antigüedad</th>'
        . '<th style="padding:10px;text-align:right">Soles</th>'
        . '<th style="padding:10px;text-align:right">Dólares</th>'
        . '</tr></thead><tbody style="border-bottom:1px solid #e4eaec">' . $rows . '</tbody></table>'
        . '<p style="margin-top:20px;color:#b91c1c;font-size:13px">Este aviso incluye únicamente saldos positivos con fecha de vencimiento anterior a hoy y documentos que no estén marcados como pagados.</p>'
        . '</div><p style="color:#78878d;font-size:11px;text-align:center">Alerta automática de Extranet Smart Business.</p>'
        . '</div></body></html>';

    $textLines = ["Cobranzas con documentos vencidos - $formattedDate", ''];
    foreach ($clients as $client) {
        $textLines[] = sprintf(
            '%s (%s): %d días, %d documento(s), S/ %s, US$ %s',
            $client['cliente_nombre'],
            $client['cliente_codigo'],
            (int) $client['dias_vencido'],
            (int) $client['documentos'],
            number_format((float) $client['deuda_pen'], 2, '.', ','),
            number_format((float) $client['deuda_usd'], 2, '.', ',')
        );
    }

    return ['subject' => $subject, 'html' => $html, 'text' => implode(PHP_EOL, $textLines)];
}

function solicitudMicrosoftGraphAlertasCobranzas(string $url, string $token, array $payload): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('La extensión cURL de PHP es obligatoria para enviar alertas de Cobranzas.');
    }
    $curl = curl_init($url);
    if ($curl === false) {
        throw new RuntimeException('No se pudo inicializar la conexión con Microsoft Graph.');
    }
    $encoded = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($encoded === false) {
        throw new RuntimeException('No se pudo preparar el correo de Cobranzas.');
    }
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => $encoded,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 45,
    ]);
    $response = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $error = curl_error($curl);
    curl_close($curl);
    if ($response === false) {
        throw new RuntimeException('No se pudo enviar el correo de Cobranzas: ' . $error);
    }
    $body = $response === '' ? [] : json_decode($response, true);
    if ($status < 200 || $status >= 300) {
        $detail = is_array($body) ? ($body['error']['message'] ?? 'Respuesta rechazada por Microsoft Graph.') : 'Respuesta rechazada por Microsoft Graph.';
        throw new RuntimeException('Microsoft Graph no aceptó el correo de Cobranzas: ' . $detail);
    }
    return is_array($body) ? $body : [];
}

function enviarCorreoAlertasCobranzas(array $config, string $subject, string $html): void
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('La extensión cURL de PHP es obligatoria para enviar alertas de Cobranzas.');
    }
    $tokenUrl = 'https://login.microsoftonline.com/' . rawurlencode($config['tenant_id']) . '/oauth2/v2.0/token';
    $curl = curl_init($tokenUrl);
    if ($curl === false) {
        throw new RuntimeException('No se pudo inicializar la autenticación con Microsoft Graph.');
    }
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'client_id' => $config['client_id'],
            'client_secret' => $config['client_secret'],
            'scope' => 'https://graph.microsoft.com/.default',
            'grant_type' => 'client_credentials',
        ]),
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 45,
    ]);
    $response = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $error = curl_error($curl);
    curl_close($curl);
    $tokenBody = is_string($response) ? json_decode($response, true) : null;
    if ($response === false || $status < 200 || $status >= 300 || !is_array($tokenBody) || !is_string($tokenBody['access_token'] ?? null)) {
        $detail = is_array($tokenBody) ? ($tokenBody['error_description'] ?? $error) : $error;
        throw new RuntimeException('No se pudo autenticar la aplicación de Cobranzas con Microsoft: ' . $detail);
    }

    solicitudMicrosoftGraphAlertasCobranzas(
        'https://graph.microsoft.com/v1.0/users/' . rawurlencode($config['sender_email']) . '/sendMail',
        $tokenBody['access_token'],
        [
            'message' => [
                'subject' => $subject,
                'body' => ['contentType' => 'HTML', 'content' => $html],
                'from' => [
                    'emailAddress' => ['address' => $config['sender_email']],
                ],
                'toRecipients' => array_map(
                    static fn(string $email): array => ['emailAddress' => ['address' => $email]],
                    $config['recipient_emails']
                ),
            ],
            'saveToSentItems' => true,
        ]
    );
}
