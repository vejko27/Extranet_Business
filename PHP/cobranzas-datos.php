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

function fechaPeriodoCobranzas(string $currency): string
{
    $balance = $currency === 'PEN' ? 'saldo_pen' : 'saldo_usd';
    return "CASE WHEN $balance > 0 THEN COALESCE(vencimiento_documento, emision) ELSE emision END";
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

function filtrosDocumentosCobranzas(int $loadId, string $currency, ?string $start, ?string $end, string $search = '', string $state = 'todos'): array
{
    if (!in_array($currency, ['PEN', 'USD'], true)
        || !in_array($state, ['todos', 'vencido', 'por_vencer', 'sin_vencimiento', 'favor'], true)) {
        throw new InvalidArgumentException('Selecciona filtros válidos.');
    }
    $balance = $currency === 'PEN' ? 'saldo_pen' : 'saldo_usd';
    $charge = $currency === 'PEN' ? 'cargo_pen' : 'cargo_usd';
    $credit = $currency === 'PEN' ? 'abono_pen' : 'abono_usd';
    $where = "importacion_id = :load AND ($balance <> 0 OR $charge <> 0 OR $credit <> 0)";
    $params = [':load' => $loadId];
    if ($start !== null) {
        $periodDate = fechaPeriodoCobranzas($currency);
        $where .= " AND ($periodDate) >= :start";
        $params[':start'] = $start;
        if ($end !== null) {
            $where .= " AND ($periodDate) < :end";
            $params[':end'] = $end;
        }
    }
    if (trim($search) !== '') {
        $where .= ' AND (cliente_nombre LIKE :name OR cliente_codigo LIKE :code OR documento LIKE :doc OR orden LIKE :ord)';
        foreach ([':name', ':code', ':doc', ':ord'] as $key) {
            $params[$key] = '%' . trim($search) . '%';
        }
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

function resumenCobranzas(PDO $db, int $loadId, string $currency, ?string $start = null, ?string $end = null, string $search = '', string $state = 'todos'): array
{
    $balance = $currency === 'PEN' ? 'saldo_pen' : 'saldo_usd';
    $charge = $currency === 'PEN' ? 'cargo_pen' : 'cargo_usd';
    $credit = $currency === 'PEN' ? 'abono_pen' : 'abono_usd';
    [$where, $params] = filtrosDocumentosCobranzas($loadId, $currency, $start, $end, $search, $state);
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
        COALESCE(SUM(CASE WHEN $balance > 0 AND DATEDIFF(CURDATE(), vencimiento_documento) > 90 THEN $balance ELSE 0 END), 0) AS atraso_mas_90
        FROM cobranzas_documentos WHERE $where";
    $statement = $db->prepare($sql);
    $statement->execute($params);
    return $statement->fetch();
}

function clientesConDeudaCobranzas(PDO $db, int $loadId, string $currency, string $start, string $end): array
{
    $balance = $currency === 'PEN' ? 'saldo_pen' : 'saldo_usd';
    $periodDate = fechaPeriodoCobranzas($currency);
    $statement = $db->prepare("SELECT cliente_codigo, cliente_nombre, COUNT(*) AS documentos,
        SUM($balance) AS deuda,
        SUM(CASE WHEN vencimiento_documento < CURDATE() THEN $balance ELSE 0 END) AS vencido,
        SUM(CASE WHEN vencimiento_documento >= CURDATE() THEN $balance ELSE 0 END) AS por_vencer,
        SUM(CASE WHEN vencimiento_documento IS NULL THEN $balance ELSE 0 END) AS sin_vencimiento
        FROM cobranzas_documentos
        WHERE importacion_id = ? AND ($periodDate) >= ? AND ($periodDate) < ? AND $balance > 0
        GROUP BY cliente_codigo, cliente_nombre
        ORDER BY vencido DESC, deuda DESC, cliente_nombre, cliente_codigo");
    $statement->execute([$loadId, $start, $end]);
    return $statement->fetchAll();
}
