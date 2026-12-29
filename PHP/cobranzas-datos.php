<?php
declare(strict_types=1);

function cargasCobranzas(PDO $db): array
{
    return $db->query('SELECT id, archivo, desde, hasta, registros, creado_en FROM cobranzas_importaciones ORDER BY id DESC')->fetchAll();
}

function cargaCobranzas(array $loads, mixed $requested): ?array
{
    if ($requested === null) {
        return $loads[0] ?? null;
    }
    if (!is_string($requested) || !ctype_digit($requested) || (int) $requested < 1) {
        throw new InvalidArgumentException('Selecciona una carga válida.');
    }
    foreach ($loads as $load) {
        if ((int) $load['id'] === (int) $requested) {
            return $load;
        }
    }
    throw new InvalidArgumentException('La carga seleccionada no existe.');
}

function dineroCobranzas(mixed $value, string $currency): string
{
    return ($currency === 'PEN' ? 'S/ ' : 'US$ ') . number_format((float) $value, 2, '.', ',');
}

function estadoVencimientoCobranzas(?int $days): array
{
    if ($days === null) {
        return ['texto' => 'Sin fecha', 'clase' => 'sin-fecha'];
    }
    if ($days === 0) {
        return ['texto' => 'Vence hoy', 'clase' => 'hoy'];
    }
    $count = abs($days);
    $unit = $count === 1 ? 'día' : 'días';
    return $days < 0
        ? ['texto' => "Venció hace $count $unit", 'clase' => 'vencido']
        : ['texto' => "Vence en $count $unit", 'clase' => 'proximo'];
}

function etiquetasResumenCobranzas(): array
{
    return [
        'cargos' => 'Cargos originales (sin descontar abonos)',
        'abonos' => 'Abonos totales',
        'saldo_neto' => 'Saldo positivo (sin pagos marcados)',
        'vencido' => 'Deudas vencidas (sin descontar saldo a favor)',
        'por_vencer' => 'Deudas por vencer (incluye hoy)',
        'sin_vencimiento' => 'Deudas sin fecha de vencimiento',
    ];
}

function fechaPeriodoCobranzas(string $currency): string
{
    $balance = $currency === 'PEN' ? 'saldo_pen' : 'saldo_usd';
    return "CASE WHEN $balance > 0 THEN COALESCE(vencimiento_documento, emision) ELSE emision END";
}

function condicionMesCobranzas(string $currency, ?int $month): string
{
    if ($month === null) {
        return '';
    }
    if ($month < 1 || $month > 12) {
        throw new InvalidArgumentException('Selecciona un mes válido.');
    }
    return ' AND MONTH(' . fechaPeriodoCobranzas($currency) . ') = ' . $month;
}

function aniosCobranzas(PDO $db, int $loadId, string $currency): array
{
    $balance = $currency === 'PEN' ? 'saldo_pen' : 'saldo_usd';
    $charge = $currency === 'PEN' ? 'cargo_pen' : 'cargo_usd';
    $credit = $currency === 'PEN' ? 'abono_pen' : 'abono_usd';
    $periodDate = fechaPeriodoCobranzas($currency);
    $statement = $db->prepare("SELECT DISTINCT YEAR($periodDate) AS anio FROM cobranzas_documentos
        WHERE importacion_id = ? AND ($charge <> 0 OR $credit <> 0 OR $balance <> 0) ORDER BY anio DESC");
    $statement->execute([$loadId]);
    return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
}

function clientesCobranzas(PDO $db, int $loadId): array
{
    $statement = $db->prepare('SELECT cliente_codigo, MIN(cliente_nombre) AS cliente_nombre FROM cobranzas_documentos WHERE importacion_id = ? GROUP BY cliente_codigo ORDER BY cliente_nombre, cliente_codigo');
    $statement->execute([$loadId]);
    return $statement->fetchAll();
}

function cambiarEstadoPagoCobranzas(PDO $db, int $loadId, string $clientCode, string $document, string $state, int $userId): void
{
    if ($loadId < 1 || $clientCode === '' || mb_strlen($clientCode) > 100
        || $document === '' || mb_strlen($document) > 150
        || !in_array($state, ['Pendiente', 'Pagado'], true) || $userId < 1
    ) {
        throw new InvalidArgumentException('Los datos del estado de pago no son válidos.');
    }

    $exists = $db->prepare('SELECT 1 FROM cobranzas_documentos WHERE importacion_id = ? AND cliente_codigo = ? AND documento = ? LIMIT 1');
    $exists->execute([$loadId, $clientCode, $document]);
    if ($exists->fetchColumn() === false) {
        throw new InvalidArgumentException('El documento no pertenece a la carga seleccionada.');
    }

    $statement = $db->prepare("INSERT INTO cobranzas_estados_pago (cliente_codigo, documento, estado_pago, pagado_en, pagado_por)
        VALUES (?, ?, ?, IF(? = 'Pagado', CURRENT_TIMESTAMP, NULL), ?)
        ON DUPLICATE KEY UPDATE
            pagado_en = CASE WHEN VALUES(estado_pago) = 'Pagado' THEN IF(estado_pago = 'Pagado', pagado_en, CURRENT_TIMESTAMP) ELSE NULL END,
            pagado_por = CASE WHEN VALUES(estado_pago) = 'Pagado' THEN IF(estado_pago = 'Pagado', pagado_por, VALUES(pagado_por)) ELSE NULL END,
            fecha_ingreso = CASE WHEN VALUES(estado_pago) = 'Pendiente' THEN NULL ELSE fecha_ingreso END,
            estado_pago = VALUES(estado_pago)");
    $statement->execute([$clientCode, $document, $state, $state, $state === 'Pagado' ? $userId : null]);
}

function cambiarFechaIngresoCobranzas(PDO $db, int $loadId, string $clientCode, string $document, string $date): void
{
    if ($loadId < 1 || $clientCode === '' || mb_strlen($clientCode) > 100
        || $document === '' || mb_strlen($document) > 150
    ) {
        throw new InvalidArgumentException('Los datos del documento no son válidos.');
    }
    if ($date !== '' && (preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $date, $parts) !== 1
        || (int) $parts[1] < 1000 || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]))
    ) {
        throw new InvalidArgumentException('Selecciona una fecha de ingreso válida.');
    }
    $exists = $db->prepare('SELECT 1 FROM cobranzas_documentos WHERE importacion_id = ? AND cliente_codigo = ? AND documento = ? LIMIT 1');
    $exists->execute([$loadId, $clientCode, $document]);
    if ($exists->fetchColumn() === false) {
        throw new InvalidArgumentException('El documento no pertenece a la carga seleccionada.');
    }
    $statement = $db->prepare('INSERT INTO cobranzas_estados_pago (cliente_codigo, documento, fecha_ingreso)
        VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE fecha_ingreso = VALUES(fecha_ingreso)');
    $statement->execute([$clientCode, $document, $date === '' ? null : $date]);
}

function clientesHistoricosCobranzas(PDO $db): array
{
    return $db->query('SELECT d.cliente_codigo, MIN(d.cliente_nombre) AS cliente_nombre
        FROM cobranzas_documentos d
        JOIN (SELECT cliente_codigo, MAX(importacion_id) AS importacion_id
            FROM cobranzas_documentos GROUP BY cliente_codigo) ultima
            ON ultima.cliente_codigo = d.cliente_codigo AND ultima.importacion_id = d.importacion_id
        GROUP BY d.cliente_codigo ORDER BY cliente_nombre, d.cliente_codigo')->fetchAll();
}

function documentosPagadosCobranzas(PDO $db, string $from, string $to, string $search, string $clientCode = ''): array
{
    $sql = "SELECT d.cliente_codigo, d.cliente_nombre, d.documento, d.orden, d.emision,
        d.cargo_pen, d.abono_pen, d.saldo_pen, d.cargo_usd, d.abono_usd, d.saldo_usd,
        ep.fecha_ingreso, i.creado_en AS carga_creada_en
        FROM (
            SELECT d.cliente_codigo, d.documento, MAX(d.importacion_id) AS importacion_id
            FROM cobranzas_estados_pago ep
            JOIN cobranzas_documentos d ON d.cliente_codigo = ep.cliente_codigo AND d.documento = ep.documento
            WHERE ep.estado_pago = 'Pagado' AND ep.fecha_ingreso BETWEEN ? AND ?
            GROUP BY d.cliente_codigo, d.documento
        ) ultima
        JOIN cobranzas_documentos d ON d.cliente_codigo = ultima.cliente_codigo
            AND d.documento = ultima.documento AND d.importacion_id = ultima.importacion_id
        JOIN cobranzas_estados_pago ep ON ep.cliente_codigo = d.cliente_codigo AND ep.documento = d.documento
        JOIN cobranzas_importaciones i ON i.id = d.importacion_id";
    $params = [$from, $to];
    $conditions = [];
    if ($search !== '') {
        $conditions[] = '(d.cliente_nombre LIKE ? OR d.cliente_codigo LIKE ?)';
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
    }
    if ($clientCode !== '') {
        $conditions[] = 'd.cliente_codigo = ?';
        $params[] = $clientCode;
    }
    if ($conditions) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $sql .= ' ORDER BY d.cliente_codigo, d.documento, d.fila';
    $statement = $db->prepare($sql);
    $statement->execute($params);
    return $statement->fetchAll();
}

function agregarObservacionesCobranzas(PDO $db, int $loadId, array $clientCodes, string $text, int $userId, array $attachments = []): int
{
    $text = trim($text);
    $clientCodes = array_values(array_unique($clientCodes));
    if ($loadId < 1 || $userId < 1 || $text === '' || mb_strlen($text) > 1000
        || !$clientCodes || count($clientCodes) > 100
    ) {
        throw new InvalidArgumentException('Selecciona al menos un cliente y escribe una observación de hasta 1000 caracteres.');
    }
    foreach ($clientCodes as $code) {
        if (!is_string($code) || $code === '' || mb_strlen($code) > 100) {
            throw new InvalidArgumentException('Selecciona clientes válidos.');
        }
    }

    $placeholders = implode(',', array_fill(0, count($clientCodes), '?'));
    $exists = $db->prepare("SELECT COUNT(DISTINCT cliente_codigo) FROM cobranzas_documentos WHERE importacion_id = ? AND cliente_codigo IN ($placeholders)");
    $exists->execute(array_merge([$loadId], $clientCodes));
    if ((int) $exists->fetchColumn() !== count($clientCodes)) {
        throw new InvalidArgumentException('Algún cliente no pertenece a la carga seleccionada.');
    }

    $db->beginTransaction();
    try {
        $attachmentIds = [];
        if ($attachments) {
            $insertAttachment = $db->prepare('INSERT INTO cobranzas_adjuntos (nombre, tipo, tamano, contenido, creado_por) VALUES (?, ?, ?, ?, ?)');
            foreach ($attachments as $attachment) {
                $insertAttachment->bindValue(1, $attachment['nombre']);
                $insertAttachment->bindValue(2, $attachment['tipo']);
                $insertAttachment->bindValue(3, strlen($attachment['contenido']), PDO::PARAM_INT);
                $insertAttachment->bindValue(4, $attachment['contenido'], PDO::PARAM_LOB);
                $insertAttachment->bindValue(5, $userId, PDO::PARAM_INT);
                $insertAttachment->execute();
                $attachmentIds[] = (int) $db->lastInsertId();
            }
            $link = $db->prepare('INSERT INTO cobranzas_observacion_adjuntos (observacion_id, adjunto_id) VALUES (?, ?)');
        }
        $insert = $db->prepare('INSERT INTO cobranzas_observaciones (cliente_codigo, observacion, creado_por) VALUES (?, ?, ?)');
        foreach ($clientCodes as $code) {
            $insert->execute([$code, $text, $userId]);
            $observationId = (int) $db->lastInsertId();
            foreach ($attachmentIds as $attachmentId) {
                $link->execute([$observationId, $attachmentId]);
            }
        }
        $db->commit();
    } catch (Throwable $exception) {
        $db->rollBack();
        throw $exception;
    }
    return count($clientCodes);
}

function editarObservacionCobranzas(PDO $db, int $observationId, string $text, int $userId): void
{
    $text = trim($text);
    if ($observationId < 1 || $userId < 1 || $text === '' || mb_strlen($text) > 1000) {
        throw new InvalidArgumentException('Escribe una observación de hasta 1000 caracteres.');
    }
    $exists = $db->prepare('SELECT 1 FROM cobranzas_observaciones WHERE id = ?');
    $exists->execute([$observationId]);
    if ($exists->fetchColumn() === false) {
        throw new InvalidArgumentException('La observación ya no existe.');
    }
    $db->prepare('UPDATE cobranzas_observaciones SET observacion = ?, editado_en = CURRENT_TIMESTAMP, editado_por = ? WHERE id = ?')
        ->execute([$text, $userId, $observationId]);
}

function eliminarObservacionCobranzas(PDO $db, int $observationId): void
{
    if ($observationId < 1) {
        throw new InvalidArgumentException('Observación no válida.');
    }
    $db->beginTransaction();
    try {
        $db->prepare('DELETE FROM cobranzas_observacion_adjuntos WHERE observacion_id = ?')->execute([$observationId]);
        $delete = $db->prepare('DELETE FROM cobranzas_observaciones WHERE id = ?');
        $delete->execute([$observationId]);
        if ($delete->rowCount() !== 1) {
            throw new InvalidArgumentException('La observación ya no existe.');
        }
        $db->exec('DELETE FROM cobranzas_adjuntos WHERE id NOT IN (SELECT adjunto_id FROM cobranzas_observacion_adjuntos)');
        $db->commit();
    } catch (Throwable $exception) {
        $db->rollBack();
        throw $exception;
    }
}

function observacionesClientesCobranzas(PDO $db, array $clientCodes, int $limit = 50): array
{
    $clientCodes = array_values(array_unique($clientCodes));
    if (!$clientCodes) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($clientCodes), '?'));
    $statement = $db->prepare("SELECT o.id, o.cliente_codigo, o.observacion, DATE_FORMAT(o.creado_en, '%d/%m/%Y %H:%i') AS fecha, u.nombre AS usuario,
        DATE_FORMAT(o.editado_en, '%d/%m/%Y %H:%i') AS editado_fecha, ue.nombre AS editado_usuario
        FROM cobranzas_observaciones o
        LEFT JOIN usuarios u ON u.id = o.creado_por
        LEFT JOIN usuarios ue ON ue.id = o.editado_por
        WHERE o.cliente_codigo IN ($placeholders) ORDER BY o.creado_en DESC, o.id DESC");
    $statement->execute($clientCodes);
    $grouped = [];
    $ids = [];
    foreach ($statement as $row) {
        if (count($grouped[$row['cliente_codigo']] ?? []) < $limit) {
            $row['adjuntos'] = [];
            $grouped[$row['cliente_codigo']][] = $row;
            $ids[] = (int) $row['id'];
        }
    }
    if ($ids) {
        $idPlaceholders = implode(',', array_fill(0, count($ids), '?'));
        $attachmentStatement = $db->prepare("SELECT l.observacion_id, a.id, a.nombre, a.tamano
            FROM cobranzas_observacion_adjuntos l JOIN cobranzas_adjuntos a ON a.id = l.adjunto_id
            WHERE l.observacion_id IN ($idPlaceholders) ORDER BY a.id");
        $attachmentStatement->execute($ids);
        $byObservation = [];
        foreach ($attachmentStatement as $attachment) {
            $byObservation[(int) $attachment['observacion_id']][] = $attachment;
        }
        foreach ($grouped as &$rows) {
            foreach ($rows as &$row) {
                $row['adjuntos'] = $byObservation[(int) $row['id']] ?? [];
            }
            unset($row);
        }
        unset($rows);
    }
    return $grouped;
}

function filtrosDocumentosCobranzas(int $loadId, string $currency, ?string $start, ?string $end, string $search = '', string $state = 'todos', string $parameterPrefix = '', ?string $clientCode = null, ?int $month = null): array
{
    if (!in_array($currency, ['PEN', 'USD'], true)
        || !in_array($state, ['todos', 'vencido', 'por_vencer', 'sin_vencimiento', 'favor'], true)
        || ($parameterPrefix !== '' && preg_match('/\A[a-z][a-z0-9_]*\z/', $parameterPrefix) !== 1)) {
        throw new InvalidArgumentException('Selecciona filtros válidos.');
    }
    $balance = $currency === 'PEN' ? 'saldo_pen' : 'saldo_usd';
    $charge = $currency === 'PEN' ? 'cargo_pen' : 'cargo_usd';
    $credit = $currency === 'PEN' ? 'abono_pen' : 'abono_usd';
    $loadParameter = ':' . $parameterPrefix . 'load';
    $startParameter = ':' . $parameterPrefix . 'start';
    $endParameter = ':' . $parameterPrefix . 'end';
    $where = "importacion_id = $loadParameter AND ($balance <> 0 OR $charge <> 0 OR $credit <> 0)";
    $params = [$loadParameter => $loadId];
    if ($start !== null) {
        $periodDate = fechaPeriodoCobranzas($currency);
        $where .= " AND ($periodDate) >= $startParameter";
        $params[$startParameter] = $start;
        if ($end !== null) {
            $where .= " AND ($periodDate) < $endParameter";
            $params[$endParameter] = $end;
        }
    }
    $where .= condicionMesCobranzas($currency, $month);
    if (trim($search) !== '') {
        $searchParameters = [];
        foreach (['name', 'code', 'doc', 'ord'] as $key) {
            $searchParameters[] = ':' . $parameterPrefix . $key;
            $params[':' . $parameterPrefix . $key] = '%' . trim($search) . '%';
        }
        $where .= ' AND (cliente_nombre LIKE ' . $searchParameters[0] . ' OR cliente_codigo LIKE ' . $searchParameters[1]
            . ' OR documento LIKE ' . $searchParameters[2] . ' OR orden LIKE ' . $searchParameters[3] . ')';
    }
    if ($clientCode !== null) {
        $clientParameter = ':' . $parameterPrefix . 'client';
        $where .= " AND cliente_codigo = $clientParameter";
        $params[$clientParameter] = $clientCode;
    }
    if ($state === 'vencido') {
        $where .= " AND $balance > 0 AND vencimiento_documento < CURDATE()";
    } elseif ($state === 'por_vencer') {
        $where .= " AND $balance > 0 AND vencimiento_documento >= CURDATE()";
    } elseif ($state === 'sin_vencimiento') {
        $where .= " AND $balance > 0 AND vencimiento_documento IS NULL";
    } elseif ($state === 'favor') {
        $where .= " AND $balance < 0";
    }
    return [$where, $params];
}

function filtrosDocumentosTodasMonedasCobranzas(int $loadId, ?string $start, ?string $end, string $search = '', string $state = 'todos'): array
{
    $conditions = [];
    $params = [];
    foreach (['PEN' => 'pen_', 'USD' => 'usd_'] as $currency => $parameterPrefix) {
        [$where, $currencyParams] = filtrosDocumentosCobranzas($loadId, $currency, $start, $end, $search, $state, $parameterPrefix);
        $conditions[] = '(' . $where . ')';
        $params += $currencyParams;
    }
    return [implode(' OR ', $conditions), $params];
}

function filtrosDetalleCobranzas(int $loadId, string $currency, ?string $start, ?string $end, string $search, string $state, string $detail): array
{
    [$where, $params] = filtrosDocumentosCobranzas($loadId, $currency, $start, $end, $search, $state);
    $suffix = $currency === 'PEN' ? 'pen' : 'usd';
    $balance = 'saldo_' . $suffix;
    $conditions = [
        'cargos' => "cargo_$suffix <> 0",
        'abonos' => "abono_$suffix <> 0",
        'saldo_neto' => "$balance > 0 AND NOT EXISTS (SELECT 1 FROM cobranzas_estados_pago ep
            WHERE ep.cliente_codigo = cobranzas_documentos.cliente_codigo
                AND ep.documento = cobranzas_documentos.documento AND ep.estado_pago = 'Pagado')",
        'vencido' => "$balance > 0 AND vencimiento_documento < CURDATE()",
        'por_vencer' => "$balance > 0 AND vencimiento_documento >= CURDATE()",
        'sin_vencimiento' => "$balance > 0 AND vencimiento_documento IS NULL",
    ];
    if (!isset($conditions[$detail])) {
        throw new InvalidArgumentException('Selecciona un detalle válido.');
    }
    return [$where . ' AND (' . $conditions[$detail] . ')', $params];
}

function resumenCobranzas(PDO $db, int $loadId, string $currency, ?string $start = null, ?string $end = null, string $search = '', string $state = 'todos', ?string $clientCode = null, ?int $month = null): array
{
    $balance = $currency === 'PEN' ? 'saldo_pen' : 'saldo_usd';
    $charge = $currency === 'PEN' ? 'cargo_pen' : 'cargo_usd';
    $credit = $currency === 'PEN' ? 'abono_pen' : 'abono_usd';
    [$where, $params] = filtrosDocumentosCobranzas($loadId, $currency, $start, $end, $search, $state, '', $clientCode, $month);
    $isPaid = "estado_pago = 'Pagado'";
    $isUnpaid = "(estado_pago IS NULL OR estado_pago <> 'Pagado')";
    $sql = "SELECT COUNT(*) AS documentos,
        COALESCE(SUM($charge), 0) - COALESCE(SUM(CASE WHEN $balance > 0 AND $isPaid THEN $balance ELSE 0 END), 0) AS cargos,
        COALESCE(SUM($credit), 0) AS abonos,
        COALESCE(SUM(CASE WHEN $balance > 0 AND $isUnpaid THEN $balance ELSE 0 END), 0) AS saldo_neto,
        COALESCE(SUM(CASE WHEN $balance > 0 AND $isUnpaid THEN $balance ELSE 0 END), 0) AS deuda,
        COALESCE(SUM(CASE WHEN $balance < 0 THEN -$balance ELSE 0 END), 0) AS favor,
        COALESCE(SUM(CASE WHEN $balance > 0 AND $isUnpaid AND vencimiento_documento IS NULL THEN $balance ELSE 0 END), 0) AS sin_vencimiento,
        COALESCE(SUM(CASE WHEN $balance > 0 AND $isUnpaid AND vencimiento_documento < CURDATE() THEN $balance ELSE 0 END), 0) AS vencido,
        COALESCE(SUM(CASE WHEN $balance > 0 AND $isUnpaid AND vencimiento_documento >= CURDATE() THEN $balance ELSE 0 END), 0) AS por_vencer,
        COALESCE(SUM(CASE WHEN $balance > 0 AND $isUnpaid AND DATEDIFF(CURDATE(), vencimiento_documento) BETWEEN 1 AND 30 THEN $balance ELSE 0 END), 0) AS atraso_1_30,
        COALESCE(SUM(CASE WHEN $balance > 0 AND $isUnpaid AND DATEDIFF(CURDATE(), vencimiento_documento) BETWEEN 31 AND 60 THEN $balance ELSE 0 END), 0) AS atraso_31_60,
        COALESCE(SUM(CASE WHEN $balance > 0 AND $isUnpaid AND DATEDIFF(CURDATE(), vencimiento_documento) BETWEEN 61 AND 90 THEN $balance ELSE 0 END), 0) AS atraso_61_90,
        COALESCE(SUM(CASE WHEN $balance > 0 AND $isUnpaid AND DATEDIFF(CURDATE(), vencimiento_documento) BETWEEN 91 AND 180 THEN $balance ELSE 0 END), 0) AS atraso_91_180,
        COALESCE(SUM(CASE WHEN $balance > 0 AND $isUnpaid AND DATEDIFF(CURDATE(), vencimiento_documento) > 180 THEN $balance ELSE 0 END), 0) AS atraso_mas_180,
        COALESCE(SUM(CASE WHEN $balance > 0 AND $isUnpaid AND DATEDIFF(CURDATE(), vencimiento_documento) > 90 THEN $balance ELSE 0 END), 0) AS atraso_mas_90
        FROM (
            SELECT d.*, ep.estado_pago
            FROM cobranzas_documentos d
            LEFT JOIN cobranzas_estados_pago ep
                ON ep.cliente_codigo = d.cliente_codigo AND ep.documento = d.documento
        ) cobranzas_documentos
        WHERE $where";
    $statement = $db->prepare($sql);
    $statement->execute($params);
    return $statement->fetch();
}

function documentosAnalisisCobranzas(PDO $db, int $loadId, string $currency, ?string $start = null, ?string $end = null, ?string $clientCode = null, ?int $month = null): array
{
    [$where, $params] = filtrosDocumentosCobranzas(
        $loadId, $currency, $start, $end, '', 'todos', '', $clientCode, $month
    );
    $statement = $db->prepare("SELECT d.*, COALESCE(ep.estado_pago, 'Pendiente') AS estado_pago,
        ep.fecha_ingreso, DATEDIFF(CURDATE(), d.vencimiento_documento) AS dias_vencidos
        FROM (SELECT * FROM cobranzas_documentos WHERE $where) d
        LEFT JOIN cobranzas_estados_pago ep
            ON ep.cliente_codigo = d.cliente_codigo AND ep.documento = d.documento
        ORDER BY d.cliente_nombre, d.cliente_codigo, d.documento, d.id");
    $statement->execute($params);
    return $statement->fetchAll();
}

function calcularAnalisisCobranzas(array $documents, string $currency, array $paidDocuments = []): array
{
    if (!in_array($currency, ['PEN', 'USD'], true)) {
        throw new InvalidArgumentException('Selecciona una moneda válida.');
    }
    $suffix = strtolower($currency);
    $balanceColumn = 'saldo_' . $suffix;
    $analysis = [
        'cartera' => 0.0,
        'cobrado' => 0.0,
        'pendiente' => 0.0,
        'vencido' => 0.0,
        'por_vencer' => 0.0,
        'sin_vencimiento' => 0.0,
        'saldo_favor' => 0.0,
        'documentos' => 0,
        'documentos_cobrados' => 0,
        'clientes' => 0,
        'dias_promedio' => 0.0,
        'dias_maximos' => 0,
        'concentracion' => 0.0,
        'tasa_cobranza' => 0.0,
        'aging' => [
            'por_vencer' => 0.0,
            'atraso_1_30' => 0.0,
            'atraso_31_60' => 0.0,
            'atraso_61_90' => 0.0,
            'atraso_91_180' => 0.0,
            'atraso_mas_180' => 0.0,
            'sin_vencimiento' => 0.0,
        ],
        'clientes_deuda' => [],
        'potenciales' => [
            'alto' => ['clientes' => 0, 'deuda' => 0.0],
            'medio' => ['clientes' => 0, 'deuda' => 0.0],
            'bajo' => ['clientes' => 0, 'deuda' => 0.0],
        ],
        'meses' => [],
    ];
    $clients = [];
    $weightedOverdueDays = 0.0;
    foreach ($documents as $document) {
        $balance = (float) ($document[$balanceColumn] ?? 0);
        if ($balance <= 0) {
            if ($balance < 0) {
                $analysis['saldo_favor'] += -$balance;
            }
            continue;
        }
        $monthKey = substr((string) ($document['vencimiento_documento'] ?? $document['emision'] ?? ''), 0, 7);
        if (!isset($analysis['meses'][$monthKey]) && preg_match('/\A[0-9]{4}-[0-9]{2}\z/', $monthKey) === 1) {
            $analysis['meses'][$monthKey] = [
                'key' => $monthKey,
                'cobrado' => 0.0,
                'pendiente' => 0.0,
            ];
        }
        $isPaid = ($document['estado_pago'] ?? 'Pendiente') === 'Pagado';
        if ($isPaid) {
            continue;
        }

        $analysis['pendiente'] += $balance;
        $analysis['documentos']++;
        if (isset($analysis['meses'][$monthKey])) {
            $analysis['meses'][$monthKey]['pendiente'] += $balance;
        }
        $days = $document['dias_vencidos'] === null ? null : (int) $document['dias_vencidos'];
        if ($days === null) {
            $analysis['sin_vencimiento'] += $balance;
            $analysis['aging']['sin_vencimiento'] += $balance;
        } elseif ($days <= 0) {
            $analysis['por_vencer'] += $balance;
            $analysis['aging']['por_vencer'] += $balance;
        } else {
            $analysis['vencido'] += $balance;
            $weightedOverdueDays += $balance * $days;
            $analysis['dias_maximos'] = max($analysis['dias_maximos'], $days);
            $agingKey = match (true) {
                $days <= 30 => 'atraso_1_30',
                $days <= 60 => 'atraso_31_60',
                $days <= 90 => 'atraso_61_90',
                $days <= 180 => 'atraso_91_180',
                default => 'atraso_mas_180',
            };
            $analysis['aging'][$agingKey] += $balance;
        }

        $clientCode = (string) ($document['cliente_codigo'] ?? '');
        if (!isset($clients[$clientCode])) {
            $clients[$clientCode] = [
                'cliente_codigo' => $clientCode,
                'cliente_nombre' => (string) ($document['cliente_nombre'] ?? $clientCode),
                'documentos' => 0,
                'deuda' => 0.0,
                'vencido' => 0.0,
                'dias_vencidos_maximos' => 0,
                'anio_deuda' => null,
            ];
        }
        $clients[$clientCode]['documentos']++;
        $clients[$clientCode]['deuda'] += $balance;
        if ($days !== null && $days > 0) {
            $clients[$clientCode]['vencido'] += $balance;
            $clients[$clientCode]['dias_vencidos_maximos'] = max(
                $clients[$clientCode]['dias_vencidos_maximos'], $days
            );
            $dueDate = (string) ($document['vencimiento_documento'] ?? '');
            if (preg_match('/\A[0-9]{4}-/', $dueDate) === 1) {
                $dueYear = (int) substr($dueDate, 0, 4);
                $clients[$clientCode]['anio_deuda'] = $clients[$clientCode]['anio_deuda'] === null
                    ? $dueYear
                    : min((int) $clients[$clientCode]['anio_deuda'], $dueYear);
            }
        }
    }

    foreach ($paidDocuments as $document) {
        $balance = (float) ($document[$balanceColumn] ?? 0);
        if ($balance <= 0) {
            continue;
        }
        $analysis['cobrado'] += $balance;
        $analysis['documentos_cobrados']++;
        $paymentMonth = substr((string) ($document['fecha_ingreso'] ?? ''), 0, 7);
        if (preg_match('/\A[0-9]{4}-[0-9]{2}\z/', $paymentMonth) === 1) {
            $analysis['meses'][$paymentMonth] ??= [
                'key' => $paymentMonth,
                'cobrado' => 0.0,
                'pendiente' => 0.0,
            ];
            $analysis['meses'][$paymentMonth]['cobrado'] += $balance;
        }
    }
    $analysis['cartera'] = $analysis['cobrado'] + $analysis['pendiente'];
    $analysis['clientes'] = count($clients);
    $analysis['dias_promedio'] = $analysis['vencido'] > 0
        ? $weightedOverdueDays / $analysis['vencido'] : 0.0;
    $analysis['tasa_cobranza'] = $analysis['cartera'] > 0
        ? $analysis['cobrado'] / $analysis['cartera'] * 100 : 0.0;
    usort($clients, static function (array $a, array $b): int {
        return $b['deuda'] <=> $a['deuda']
            ?: strcmp($a['cliente_nombre'], $b['cliente_nombre'])
            ?: strcmp($a['cliente_codigo'], $b['cliente_codigo']);
    });
    if ($analysis['pendiente'] > 0 && $clients) {
        $analysis['concentracion'] = (float) $clients[0]['deuda'] / $analysis['pendiente'] * 100;
    }
    $accumulatedDebt = 0.0;
    foreach ($clients as &$client) {
        $startShare = $accumulatedDebt / max(0.01, $analysis['pendiente']) * 100;
        $level = $startShare < 50 ? 'alto' : ($startShare < 80 ? 'medio' : 'bajo');
        $client['potencial'] = $level;
        $analysis['potenciales'][$level]['clientes']++;
        $analysis['potenciales'][$level]['deuda'] += (float) $client['deuda'];
        $accumulatedDebt += (float) $client['deuda'];
    }
    unset($client);
    $analysis['clientes_deuda'] = $clients;
    ksort($analysis['meses']);
    return $analysis;
}

function clientesConDeudaCobranzas(PDO $db, int $loadId, string $currency, ?string $start, ?string $end, ?string $clientCode = null, ?int $month = null): array
{
    $balance = $currency === 'PEN' ? 'saldo_pen' : 'saldo_usd';
    $periodDate = fechaPeriodoCobranzas($currency);
    $periodCondition = $start === null ? '' : " AND ($periodDate) >= ?";
    if ($start !== null && $end !== null) {
        $periodCondition .= " AND ($periodDate) < ?";
    }
    $periodCondition .= condicionMesCobranzas($currency, $month);
    $clientCondition = $clientCode === null ? '' : ' AND cliente_codigo = ?';
    $statement = $db->prepare("SELECT cliente_codigo, cliente_nombre, COUNT(*) AS documentos,
        SUM($balance) AS deuda,
        SUM(CASE WHEN vencimiento_documento < CURDATE() THEN $balance ELSE 0 END) AS vencido,
        SUM(CASE WHEN vencimiento_documento >= CURDATE() THEN $balance ELSE 0 END) AS por_vencer,
        SUM(CASE WHEN vencimiento_documento IS NULL THEN $balance ELSE 0 END) AS sin_vencimiento
        FROM cobranzas_documentos
        WHERE importacion_id = ? $periodCondition AND $balance > 0 $clientCondition
            AND NOT EXISTS (SELECT 1 FROM cobranzas_estados_pago ep
                WHERE ep.cliente_codigo = cobranzas_documentos.cliente_codigo
                    AND ep.documento = cobranzas_documentos.documento AND ep.estado_pago = 'Pagado')
        GROUP BY cliente_codigo, cliente_nombre
        ORDER BY vencido DESC, deuda DESC, cliente_nombre, cliente_codigo");
    $params = [$loadId];
    if ($start !== null) {
        $params[] = $start;
        if ($end !== null) {
            $params[] = $end;
        }
    }
    if ($clientCode !== null) {
        $params[] = $clientCode;
    }
    $statement->execute($params);
    return $statement->fetchAll();
}

function clientesConDeudaUnificadaCobranzas(PDO $db, int $loadId, ?string $start, ?string $end, ?string $clientCode = null, ?int $month = null, string $search = ''): array
{
    $selections = [];
    $totals = [];
    $params = [':base_load' => $loadId];
    foreach (['PEN' => 'pen', 'USD' => 'usd'] as $currency => $suffix) {
        [$where, $currencyParams] = filtrosDocumentosCobranzas($loadId, $currency, $start, $end, '', 'todos', $suffix . '_', $clientCode, $month);
        $params += $currencyParams;
        $selections[] = "CASE WHEN $where AND saldo_$suffix > 0 THEN saldo_$suffix ELSE 0 END AS pendiente_$suffix";
        $totals[] = "SUM(pendiente_$suffix) AS deuda_$suffix";
        $totals[] = "SUM(CASE WHEN vencimiento_documento < CURDATE() THEN pendiente_$suffix ELSE 0 END) AS vencido_$suffix";
        $totals[] = "SUM(CASE WHEN vencimiento_documento >= CURDATE() THEN pendiente_$suffix ELSE 0 END) AS por_vencer_$suffix";
        $totals[] = "SUM(CASE WHEN vencimiento_documento IS NULL THEN pendiente_$suffix ELSE 0 END) AS sin_vencimiento_$suffix";
    }
    $having = '';
    if ($search !== '') {
        $having = ' HAVING (cliente_nombre LIKE :search_name OR cliente_codigo LIKE :search_code)';
        $params[':search_name'] = '%' . $search . '%';
        $params[':search_code'] = '%' . $search . '%';
    }
    $statement = $db->prepare('SELECT cliente_codigo, MIN(cliente_nombre) AS cliente_nombre,
        COUNT(DISTINCT documento) AS documentos, ' . implode(', ', $totals) . '
        FROM (
            SELECT cliente_codigo, cliente_nombre, documento, vencimiento_documento, ' . implode(', ', $selections) . '
            FROM cobranzas_documentos
            WHERE importacion_id = :base_load
                AND NOT EXISTS (SELECT 1 FROM cobranzas_estados_pago ep
                    WHERE ep.cliente_codigo = cobranzas_documentos.cliente_codigo
                        AND ep.documento = cobranzas_documentos.documento AND ep.estado_pago = \'Pagado\')
        ) pendientes
        WHERE pendiente_pen > 0 OR pendiente_usd > 0
        GROUP BY cliente_codigo' . $having . '
        ORDER BY cliente_nombre, cliente_codigo');
    $statement->execute($params);
    return $statement->fetchAll();
}

function documentosClientesConDeudaCobranzas(PDO $db, int $loadId, string $currency, ?string $start, ?string $end, array $clients, ?int $month = null): array
{
    if (!$clients) {
        return [];
    }
    if (!in_array($currency, ['PEN', 'USD', 'TODOS'], true)) {
        throw new InvalidArgumentException('Selecciona una moneda válida.');
    }
    $selections = [];
    $params = [];
    foreach ($clients as $index => $client) {
        $selections[] = 'SELECT ? AS indice, ? AS codigo, ? AS nombre';
        array_push($params, $index, $client['cliente_codigo'], $client['cliente_nombre']);
    }
    $conditions = [];
    $filterParams = [];
    foreach ($currency === 'TODOS' ? ['PEN', 'USD'] : [$currency] as $documentCurrency) {
        $balance = $documentCurrency === 'PEN' ? 'saldo_pen' : 'saldo_usd';
        $periodDate = fechaPeriodoCobranzas($documentCurrency);
        $periodCondition = $start === null ? '' : " AND ($periodDate) >= ?";
        if ($start !== null) {
            $filterParams[] = $start;
            if ($end !== null) {
                $periodCondition .= " AND ($periodDate) < ?";
                $filterParams[] = $end;
            }
        }
        $periodCondition .= condicionMesCobranzas($documentCurrency, $month);
        $conditions[] = "(d.$balance > 0 $periodCondition)";
    }
    $nameCondition = $currency === 'TODOS' ? '' : ' AND d.cliente_nombre = seleccion.nombre';
    $statement = $db->prepare('SELECT DISTINCT seleccion.indice, d.documento FROM cobranzas_documentos d
        JOIN (' . implode(' UNION ALL ', $selections) . ") seleccion
        ON d.cliente_codigo = seleccion.codigo $nameCondition
        WHERE d.importacion_id = ? AND (" . implode(' OR ', $conditions) . ")
            AND NOT EXISTS (SELECT 1 FROM cobranzas_estados_pago ep
                WHERE ep.cliente_codigo = d.cliente_codigo
                    AND ep.documento = d.documento AND ep.estado_pago = 'Pagado')
        ORDER BY seleccion.indice, d.documento");
    $params[] = $loadId;
    array_push($params, ...$filterParams);
    $statement->execute($params);
    $documents = array_fill(0, count($clients), []);
    foreach ($statement as $row) {
        $documents[(int) $row['indice']][] = $row['documento'];
    }
    return $documents;
}
