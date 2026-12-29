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
    $statement = $db->prepare("SELECT YEAR(vencimiento_documento) AS anio,
        MONTH(vencimiento_documento) AS mes, cliente_codigo, MIN(cliente_nombre) AS cliente_nombre,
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
        GROUP BY YEAR(vencimiento_documento), MONTH(vencimiento_documento), cliente_codigo
        HAVING deuda_pen > 0 OR deuda_usd > 0
        ORDER BY anio DESC, mes DESC, cliente_nombre, cliente_codigo");
    $statement->execute([$loadId]);
    return $statement->fetchAll();
}

function crearCorreoAlertasCobranzas(array $clients, DateTimeImmutable $date, array $load, string $logoSource = 'cid:smart-business-logo'): array
{
    $formattedDate = $date->format('d/m/Y');
    $totalPen = array_sum(array_map(static fn(array $client): float => (float) $client['deuda_pen'], $clients));
    $totalUsd = array_sum(array_map(static fn(array $client): float => (float) $client['deuda_usd'], $clients));
    $documentCount = array_sum(array_map(static fn(array $client): int => (int) $client['documentos'], $clients));
    $escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $monthNames = [
        1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
        5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
        9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
    ];
    $grouped = [];
    foreach ($clients as $client) {
        $grouped[(int) $client['anio']][(int) $client['mes']][] = $client;
    }

    $sections = '';
    foreach ($grouped as $year => $months) {
        $sections .= '<section style="margin-top:24px">'
            . '<h2 style="margin:0 0 10px;padding:10px 14px;border-radius:8px;background:#00394a;color:#fff;font-size:19px">Año ' . $year . '</h2>';
        foreach ($months as $month => $monthClients) {
            $monthPen = array_sum(array_map(static fn(array $client): float => (float) $client['deuda_pen'], $monthClients));
            $monthUsd = array_sum(array_map(static fn(array $client): float => (float) $client['deuda_usd'], $monthClients));
            $monthDocuments = array_sum(array_map(static fn(array $client): int => (int) $client['documentos'], $monthClients));
            $rows = '';
            foreach ($monthClients as $client) {
                $rows .= '<tr>'
                    . '<td style="padding:11px 12px;border-bottom:1px solid #e4eaec"><strong>' . $escape($client['cliente_nombre']) . '</strong><br><span style="color:#63747b;font-size:12px">RUC/Código: ' . $escape($client['cliente_codigo']) . '</span></td>'
                    . '<td style="padding:11px 12px;border-bottom:1px solid #e4eaec;text-align:center">' . (int) $client['documentos'] . '</td>'
                    . '<td style="padding:11px 12px;border-bottom:1px solid #e4eaec"><strong>' . (int) $client['dias_vencido'] . ' días</strong><br><span style="color:#63747b;font-size:12px">Desde ' . $escape((new DateTimeImmutable($client['vencimiento_mas_antiguo']))->format('d/m/Y')) . '</span></td>'
                    . '<td style="padding:11px 12px;border-bottom:1px solid #e4eaec;white-space:nowrap;text-align:right;color:#9c3d2e;font-weight:700">S/ ' . number_format((float) $client['deuda_pen'], 2, '.', ',') . '</td>'
                    . '<td style="padding:11px 12px;border-bottom:1px solid #e4eaec;white-space:nowrap;text-align:right;color:#9c3d2e;font-weight:700">US$ ' . number_format((float) $client['deuda_usd'], 2, '.', ',') . '</td>'
                    . '</tr>';
            }
            $sections .= '<h3 style="margin:14px 0 0;padding:9px 12px;border:1px solid #b8cbd1;border-bottom:0;border-radius:8px 8px 0 0;background:#e7f5f8;color:#00566c;font-size:15px">'
                . $monthNames[$month] . ' · ' . count(array_unique(array_column($monthClients, 'cliente_codigo'))) . ' clientes · ' . $monthDocuments
                . ' documentos · S/ ' . number_format($monthPen, 2, '.', ',') . ' · US$ ' . number_format($monthUsd, 2, '.', ',') . '</h3>'
                . '<table role="presentation" style="width:100%;border:1px solid #b8cbd1;border-top:0;border-collapse:collapse;background:#fff;font-size:13px">'
                . '<thead><tr style="background:#087f9d;color:#fff">'
                . '<th style="padding:10px 12px;text-align:left">Cliente</th>'
                . '<th style="padding:10px 12px">Documentos</th>'
                . '<th style="padding:10px 12px;text-align:left">Antigüedad</th>'
                . '<th style="padding:10px 12px;text-align:right">Soles</th>'
                . '<th style="padding:10px 12px;text-align:right">Dólares</th>'
                . '</tr></thead><tbody>' . $rows . '</tbody></table>';
        }
        $sections .= '</section>';
    }

    $clientCount = count(array_unique(array_column($clients, 'cliente_codigo')));
    $subject = "Recordatorio semanal de Cobranzas vencidas - $formattedDate";
    $html = '<!doctype html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
        . '<body style="margin:0;padding:0;background:#eef3f6;color:#203d48;font-family:Arial,sans-serif">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="width:100%;background:#eef3f6;border-collapse:collapse">'
        . '<tr><td align="center" style="padding:24px 12px">'
        . '<table role="presentation" width="760" cellspacing="0" cellpadding="0" style="width:100%;max-width:760px;border-collapse:collapse;background:#fff;border:1px solid #d8e3e7;border-radius:14px;overflow:hidden">'
        . '<tr><td style="padding:28px 32px 24px;border-top:6px solid #087f9d">'
        . '<table role="presentation" cellspacing="0" cellpadding="0" style="border-collapse:collapse"><tr>'
        . '<td width="66" valign="top" style="width:66px;padding-right:16px"><img src="' . $escape($logoSource) . '" alt="Smart Business Corporation" width="64" height="64" style="display:block;width:64px;height:64px;object-fit:contain;border:0"></td>'
        . '<td valign="middle"><div style="color:#087f9d;font-size:11px;font-weight:700;letter-spacing:1.4px">SMART BUSINESS CORPORATION</div>'
        . '<h1 style="margin:4px 0 3px;color:#00394a;font-size:28px;line-height:1.15">Cobranzas vencidas</h1>'
        . '<p style="margin:0;color:#536a73;font-size:13px">Reporte semanal · ' . $formattedDate . '</p></td>'
        . '</tr></table></td></tr>'
        . '<tr><td style="padding:0 32px 24px">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="width:100%;border-collapse:separate;border-spacing:8px 0">'
        . '<tr>'
        . '<td width="25%" style="width:25%;padding:16px 12px;border:1px solid #cfeaf0;border-radius:10px;background:#f0fbfd;vertical-align:top;text-align:center">'
        . '<strong style="display:block;color:#006d88;font-size:23px;line-height:1">' . $clientCount . '</strong><span style="display:block;margin-top:7px;color:#536a73;font-size:11px;line-height:1.3">Clientes vencidos</span></td>'
        . '<td width="25%" style="width:25%;padding:16px 12px;border:1px solid #cfeaf0;border-radius:10px;background:#f0fbfd;vertical-align:top;text-align:center">'
        . '<strong style="display:block;color:#006d88;font-size:23px;line-height:1">' . $documentCount . '</strong><span style="display:block;margin-top:7px;color:#536a73;font-size:11px;line-height:1.3">Documentos pendientes</span></td>'
        . '<td width="25%" style="width:25%;padding:16px 12px;border:1px solid #f2d2cc;border-radius:10px;background:#fff5f3;vertical-align:top;text-align:center">'
        . '<strong style="display:block;color:#b42318;font-size:19px;line-height:1.2">S/ ' . number_format($totalPen, 2, '.', ',') . '</strong><span style="display:block;margin-top:7px;color:#6f7e84;font-size:11px;line-height:1.3">Saldo en soles</span></td>'
        . '<td width="25%" style="width:25%;padding:16px 12px;border:1px solid #f2d2cc;border-radius:10px;background:#fff5f3;vertical-align:top;text-align:center">'
        . '<strong style="display:block;color:#b42318;font-size:19px;line-height:1.2">US$ ' . number_format($totalUsd, 2, '.', ',') . '</strong><span style="display:block;margin-top:7px;color:#6f7e84;font-size:11px;line-height:1.3">Saldo en dólares</span></td>'
        . '</tr></table></td></tr>'
        . '<tr><td style="padding:0 32px 20px"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="width:100%;border-collapse:collapse"><tr>'
        . '<td style="padding:13px 16px;border-left:4px solid #087f9d;background:#f4f8fa;color:#536a73;font-size:12px;line-height:1.5"><strong style="color:#203d48">Carga considerada:</strong> ' . $escape($load['archivo'])
        . '<br>Reporte del ' . $escape((new DateTimeImmutable($load['desde']))->format('d/m/Y'))
        . ' al ' . $escape((new DateTimeImmutable($load['hasta']))->format('d/m/Y')) . '</td>'
        . '</tr></table></td></tr>'
        . '<tr><td style="padding:0 32px 28px">'
        . $sections
        . '<p style="margin:20px 0 0;padding:12px 15px;border:1px solid #f5d49b;border-radius:8px;background:#fffbeb;color:#854d0e;font-size:12px;line-height:1.5">Este aviso incluye únicamente saldos positivos vencidos antes de hoy y documentos que no estén marcados como pagados.</p>'
        . '</td></tr>'
        . '<tr><td style="padding:14px 32px;border-top:1px solid #e4eaec;background:#f8fafb;color:#78878d;font-size:10px;text-align:center">Alerta automática de Extranet Smart Business · Generada el ' . $formattedDate . '</td></tr>'
        . '</table></td></tr></table></body></html>';

    $textLines = ["Cobranzas con documentos vencidos - $formattedDate", ''];
    foreach ($grouped as $year => $months) {
        $textLines[] = "AÑO $year";
        foreach ($months as $month => $monthClients) {
            $textLines[] = '  ' . $monthNames[$month];
            foreach ($monthClients as $client) {
                $textLines[] = sprintf(
                    '    %s (%s): %d días, %d documento(s), S/ %s, US$ %s',
                    $client['cliente_nombre'],
                    $client['cliente_codigo'],
                    (int) $client['dias_vencido'],
                    (int) $client['documentos'],
                    number_format((float) $client['deuda_pen'], 2, '.', ','),
                    number_format((float) $client['deuda_usd'], 2, '.', ',')
                );
            }
        }
    }

    return ['subject' => $subject, 'html' => $html, 'text' => implode(PHP_EOL, $textLines)];
}

function procesarAlertaSemanalCobranzas(PDO $db, array $config, DateTimeImmutable $today): array
{
    $weekStart = $today->modify('monday this week');
    $load = $db->query('SELECT id, archivo, desde, hasta FROM cobranzas_importaciones ORDER BY id DESC LIMIT 1')->fetch();
    if (!$load) {
        return ['estado' => 'sin_carga', 'enviado' => false, 'clientes' => 0, 'documentos' => 0];
    }

    $clients = clientesVencidosAlertasCobranzas($db, (int) $load['id']);
    $clientCount = count(array_unique(array_column($clients, 'cliente_codigo')));
    $documentCount = array_sum(array_map(static fn(array $client): int => (int) $client['documentos'], $clients));
    $insert = $db->prepare('INSERT IGNORE INTO cobranzas_alertas_email
        (semana_inicio, clientes, documentos, destinatarios) VALUES (?, ?, ?, ?)');
    $insert->execute([
        $weekStart->format('Y-m-d'),
        $clientCount,
        $documentCount,
        implode(',', $config['recipient_emails']),
    ]);
    if ($insert->rowCount() === 0) {
        return ['estado' => 'procesado', 'enviado' => false, 'clientes' => $clientCount, 'documentos' => $documentCount];
    }
    $alertId = (int) $db->lastInsertId();
    if (!$clients) {
        return ['estado' => 'sin_clientes', 'enviado' => false, 'clientes' => 0, 'documentos' => 0];
    }

    try {
        $mail = crearCorreoAlertasCobranzas($clients, $today, $load);
        enviarCorreoAlertasCobranzas($config, $mail['subject'], $mail['html']);
        $db->prepare('UPDATE cobranzas_alertas_email SET enviado = 1, enviado_en = NOW() WHERE id = ?')
            ->execute([$alertId]);
    } catch (Throwable $exception) {
        $db->prepare('DELETE FROM cobranzas_alertas_email WHERE id = ? AND enviado = 0')->execute([$alertId]);
        throw $exception;
    }

    return ['estado' => 'enviado', 'enviado' => true, 'clientes' => $clientCount, 'documentos' => $documentCount];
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

    $logoPath = dirname(__DIR__, 2) . '/Logo/favicon-business.png';
    if (!is_file($logoPath)) {
        throw new RuntimeException('No se encontró el logotipo para la alerta de Cobranzas.');
    }
    $logoContent = file_get_contents($logoPath);
    if ($logoContent === false) {
        throw new RuntimeException('No se pudo leer el logotipo para la alerta de Cobranzas.');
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
                'attachments' => [[
                    '@odata.type' => '#microsoft.graph.fileAttachment',
                    'name' => 'smart-business-logo.png',
                    'contentType' => 'image/png',
                    'contentBytes' => base64_encode($logoContent),
                    'contentId' => 'smart-business-logo',
                    'isInline' => true,
                ]],
            ],
            'saveToSentItems' => true,
        ]
    );
}
