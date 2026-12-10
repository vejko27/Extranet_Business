<?php
declare(strict_types=1);

function filasCargaCobranzas(PDO $db, int $loadId): array
{
    $statement = $db->prepare('SELECT fila, cliente_codigo, cliente_nombre, emision, recepcion, vencimiento_documento, eta, vencimiento, documento, orden, master, house, orden_compra, referencia, tipo_cambio, cargo_pen, abono_pen, saldo_pen, cargo_usd, abono_usd, saldo_usd FROM cobranzas_documentos WHERE importacion_id = ? ORDER BY fila');
    $statement->execute([$loadId]);
    return $statement->fetchAll(PDO::FETCH_NUM);
}

function fechasIngresoCargaCobranzas(PDO $db, int $loadId): array
{
    $statement = $db->prepare("SELECT DISTINCT d.cliente_codigo, d.documento, ep.fecha_ingreso
        FROM cobranzas_documentos d
        JOIN cobranzas_estados_pago ep ON ep.cliente_codigo = d.cliente_codigo AND ep.documento = d.documento
        WHERE d.importacion_id = ? AND ep.fecha_ingreso IS NOT NULL");
    $statement->execute([$loadId]);
    $dates = [];
    foreach ($statement->fetchAll() as $row) {
        $key = json_encode([$row['cliente_codigo'], $row['documento']], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $dates[$key] = $row['fecha_ingreso'];
    }
    return $dates;
}

function agruparDocumentosCobranzas(array $rows): array
{
    $groups = [];
    foreach ($rows as $row) {
        $key = json_encode([$row[1], $row[8]], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if (!isset($groups[$key])) {
            $groups[$key] = ['codigo' => $row[1], 'nombre' => $row[2], 'documento' => $row[8], 'filas' => [], 'importes' => array_fill(0, 6, 0), 'firmas' => []];
        }
        $groups[$key]['filas'][] = $row;
        foreach (array_slice($row, 15, 6) as $index => $amount) {
            $groups[$key]['importes'][$index] += cobranzaCentimos($amount, (int) $row[0]);
        }
        $groups[$key]['firmas'][] = json_encode(array_slice($row, 1), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
    foreach ($groups as &$group) {
        sort($group['firmas'], SORT_STRING);
    }
    unset($group);
    return $groups;
}

function compararCobranzas(array $before, array $after): array
{
    $old = agruparDocumentosCobranzas($before);
    $new = agruparDocumentosCobranzas($after);
    $changes = ['nuevos' => [], 'modificados' => [], 'ausentes' => [], 'clientes_nuevos' => [], 'sin_cambio' => 0];
    $oldClients = [];
    foreach ($old as $group) {
        $oldClients[$group['codigo']] = true;
    }
    foreach ($new as $key => $group) {
        if (!isset($oldClients[$group['codigo']])) {
            $changes['clientes_nuevos'][$group['codigo']] = $group['nombre'];
        }
        if (!isset($old[$key])) {
            $changes['nuevos'][] = ['antes' => null, 'despues' => $group];
        } elseif ($old[$key]['firmas'] !== $group['firmas']) {
            $changes['modificados'][] = ['antes' => $old[$key], 'despues' => $group];
        } else {
            $changes['sin_cambio']++;
        }
    }
    foreach ($old as $key => $group) {
        if (!isset($new[$key])) {
            $changes['ausentes'][] = ['antes' => $group, 'despues' => null];
        }
    }
    return $changes;
}
