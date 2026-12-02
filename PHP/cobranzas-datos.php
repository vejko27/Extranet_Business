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

function etiquetasResumenCobranzas(): array
{
    return [
        'cargos' => 'Cargos originales (sin descontar abonos)',
        'abonos' => 'Abonos totales',
        'saldo_neto' => 'Saldo total (como en el Excel)',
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
        'saldo_neto' => "$balance <> 0",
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
    $sql = "SELECT COUNT(*) AS documentos,
        COALESCE(SUM($charge), 0) AS cargos,
        COALESCE(SUM($credit), 0) AS abonos,
        COALESCE(SUM($balance), 0) AS saldo_neto,
        COALESCE(SUM(CASE WHEN $balance > 0 THEN $balance ELSE 0 END), 0) AS deuda,
        COALESCE(SUM(CASE WHEN $balance < 0 THEN -$balance ELSE 0 END), 0) AS favor,
        COALESCE(SUM(CASE WHEN $balance > 0 AND vencimiento_documento IS NULL THEN $balance ELSE 0 END), 0) AS sin_vencimiento,
        COALESCE(SUM(CASE WHEN $balance > 0 AND vencimiento_documento < CURDATE() THEN $balance ELSE 0 END), 0) AS vencido,
        COALESCE(SUM(CASE WHEN $balance > 0 AND vencimiento_documento >= CURDATE() THEN $balance ELSE 0 END), 0) AS por_vencer,
        COALESCE(SUM(CASE WHEN $balance > 0 AND DATEDIFF(CURDATE(), vencimiento_documento) BETWEEN 1 AND 30 THEN $balance ELSE 0 END), 0) AS atraso_1_30,
        COALESCE(SUM(CASE WHEN $balance > 0 AND DATEDIFF(CURDATE(), vencimiento_documento) BETWEEN 31 AND 60 THEN $balance ELSE 0 END), 0) AS atraso_31_60,
        COALESCE(SUM(CASE WHEN $balance > 0 AND DATEDIFF(CURDATE(), vencimiento_documento) BETWEEN 61 AND 90 THEN $balance ELSE 0 END), 0) AS atraso_61_90,
        COALESCE(SUM(CASE WHEN $balance > 0 AND DATEDIFF(CURDATE(), vencimiento_documento) BETWEEN 91 AND 180 THEN $balance ELSE 0 END), 0) AS atraso_91_180,
        COALESCE(SUM(CASE WHEN $balance > 0 AND DATEDIFF(CURDATE(), vencimiento_documento) > 180 THEN $balance ELSE 0 END), 0) AS atraso_mas_180,
        COALESCE(SUM(CASE WHEN $balance > 0 AND DATEDIFF(CURDATE(), vencimiento_documento) > 90 THEN $balance ELSE 0 END), 0) AS atraso_mas_90
        FROM cobranzas_documentos WHERE $where";
    $statement = $db->prepare($sql);
    $statement->execute($params);
    return $statement->fetch();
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

function documentosClientesConDeudaCobranzas(PDO $db, int $loadId, string $currency, ?string $start, ?string $end, array $clients, ?int $month = null): array
{
    if (!$clients) {
        return [];
    }
    if (!in_array($currency, ['PEN', 'USD'], true)) {
        throw new InvalidArgumentException('Selecciona una moneda válida.');
    }
    $selections = [];
    $params = [];
    foreach ($clients as $index => $client) {
        $selections[] = 'SELECT ? AS indice, ? AS codigo, ? AS nombre';
        array_push($params, $index, $client['cliente_codigo'], $client['cliente_nombre']);
    }
    $balance = $currency === 'PEN' ? 'saldo_pen' : 'saldo_usd';
    $periodDate = fechaPeriodoCobranzas($currency);
    $periodCondition = $start === null ? '' : " AND ($periodDate) >= ?";
    if ($start !== null && $end !== null) {
        $periodCondition .= " AND ($periodDate) < ?";
    }
    $periodCondition .= condicionMesCobranzas($currency, $month);
    $statement = $db->prepare('SELECT seleccion.indice, d.documento FROM cobranzas_documentos d
        JOIN (' . implode(' UNION ALL ', $selections) . ") seleccion
        ON d.cliente_codigo = seleccion.codigo AND d.cliente_nombre = seleccion.nombre
        WHERE d.importacion_id = ? $periodCondition AND d.$balance > 0
        ORDER BY seleccion.indice, d.documento");
    $params[] = $loadId;
    if ($start !== null) {
        $params[] = $start;
        if ($end !== null) {
            $params[] = $end;
        }
    }
    $statement->execute($params);
    $documents = array_fill(0, count($clients), []);
    foreach ($statement as $row) {
        $documents[(int) $row['indice']][] = $row['documento'];
    }
    return $documents;
}
