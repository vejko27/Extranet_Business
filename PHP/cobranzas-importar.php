<?php
declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\Reader\Xls;
use PhpOffice\PhpSpreadsheet\Shared\Date;

function cobranzaFecha(mixed $value, bool $required, int $row): ?string
{
    if ($value === null || $value === '') {
        if ($required) {
            throw new InvalidArgumentException("Falta una fecha obligatoria en la fila $row.");
        }
        return null;
    }
    if (is_numeric($value) && !is_string($value)) {
        if ($value < 1 || $value > 2958465) {
            throw new InvalidArgumentException("Fecha inválida en la fila $row.");
        }
        return Date::excelToDateTimeObject((float) $value)->format('Y-m-d');
    }
    $date = DateTimeImmutable::createFromFormat('!d/m/Y', (string) $value);
    if (!$date || $date->format('d/m/Y') !== $value) {
        throw new InvalidArgumentException("Fecha inválida en la fila $row.");
    }
    return $date->format('Y-m-d');
}

function cobranzaTexto(mixed $value, int $max, int $row, bool $required = false): string
{
    if (!is_string($value) && !is_numeric($value) && $value !== null) {
        throw new InvalidArgumentException("Texto inválido en la fila $row.");
    }
    $text = trim((string) $value);
    if (($required && $text === '') || mb_strlen($text) > $max) {
        throw new InvalidArgumentException("Texto faltante o demasiado largo en la fila $row.");
    }
    return $text;
}

function cobranzaCentimos(mixed $value, int $row): int
{
    if (!is_numeric($value) || !is_finite((float) $value) || abs((float) $value) > 999999999999) {
        throw new InvalidArgumentException("Importe inválido en la fila $row.");
    }
    return (int) round((float) $value * 100);
}

function cobranzaDecimal(int $cents): string
{
    return ($cents < 0 ? '-' : '') . intdiv(abs($cents), 100) . '.' . str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
}

function prepararCobranzas(PDO $db, array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)
        || !is_uploaded_file($file['tmp_name']) || !is_int($file['size'] ?? null)
        || $file['size'] < 1 || $file['size'] > 10 * 1024 * 1024
        || strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION)) !== 'xls'
    ) {
        throw new InvalidArgumentException('Selecciona un archivo .xls válido de hasta 10 MB.');
    }
    if (!is_file(dirname(__DIR__) . '/vendor/autoload.php')) {
        throw new RuntimeException('Falta instalar el lector de Excel en el servidor.');
    }
    require_once dirname(__DIR__) . '/vendor/autoload.php';
    $hash = hash_file('sha256', $file['tmp_name']);
    if ($hash === false) {
        throw new RuntimeException('No se pudo leer el archivo recibido.');
    }
    $duplicate = $db->prepare('SELECT id FROM cobranzas_importaciones WHERE huella = ?');
    $duplicate->execute([$hash]);
    if ($duplicate->fetchColumn() !== false) {
        throw new InvalidArgumentException('Este archivo ya fue importado. Puedes consultarlo en el historial.');
    }

    $reader = new Xls();
    $reader->setReadDataOnly(true);
    $info = $reader->listWorksheetInfo($file['tmp_name']);
    if (count($info) !== 1 || $info[0]['totalRows'] > 10000 || $info[0]['totalColumns'] > 23) {
        throw new InvalidArgumentException('El archivo debe tener una hoja y un máximo de 10 000 filas y 23 columnas.');
    }
    $spreadsheet = $reader->load($file['tmp_name']);
    try {
        $sheet = $spreadsheet->getSheet(0);
        $headers = [
            'A' => 'Fch. Emisión', 'B' => 'Fch. Recepción', 'C' => 'Plazo Dcto.', 'D' => 'Fch. Vcto.',
            'E' => 'Días', 'F' => 'Fch. ETA/ETD', 'G' => 'Plazo Cob.', 'H' => 'Fch. Vcto.Cob.',
            'I' => 'Días Cob.', 'J' => 'Operación/Documento', 'K' => 'Orden', 'L' => 'Master',
            'M' => 'House', 'N' => 'Orden compra', 'O' => 'Referencia', 'P' => 'T.C.',
            'Q' => 'Cargo S/', 'R' => 'Abono S/', 'S' => 'Saldo S/', 'T' => 'Cargo US$',
            'U' => 'Abono US$', 'V' => 'Saldo US$',
        ];
        foreach ($headers as $column => $header) {
            if ($sheet->getCell($column . '7')->getValue() !== $header) {
                throw new InvalidArgumentException('El archivo no tiene las columnas esperadas del reporte de cuentas por cobrar.');
            }
        }
        $range = $sheet->getCell('J5')->getValue();
        if (!is_string($range) || !preg_match('/Desde:\s*(\d{2}\/\d{2}\/\d{4})\s+Hasta:\s*(\d{2}\/\d{2}\/\d{4})/u', $range, $matches)) {
            throw new InvalidArgumentException('No se encontró el rango de fechas del reporte.');
        }
        $from = cobranzaFecha($matches[1], true, 5);
        $to = cobranzaFecha($matches[2], true, 5);
        if ($from > $to) {
            throw new InvalidArgumentException('El rango de fechas del reporte es inválido.');
        }
        $rows = [];
        $client = null;
        $subtotal = array_fill(0, 6, 0);
        $total = array_fill(0, 6, 0);
        $foundTotal = false;
        $columns = ['Q', 'R', 'S', 'T', 'U', 'V'];
        for ($row = 8; $row <= $sheet->getHighestDataRow(); $row++) {
            foreach (range('A', 'W') as $column) {
                if ($sheet->getCell($column . $row)->getDataType() === 'f') {
                    throw new InvalidArgumentException("El archivo contiene una fórmula en la fila $row; exporta valores sin fórmulas.");
                }
            }
            $marker = $sheet->getCell('W' . $row)->getValue();
            if (!is_numeric($marker) || (int) $marker != $marker || !in_array((int) $marker, [0, 1, 2, 3, 4], true)) {
                throw new InvalidArgumentException("Tipo de fila no reconocido en la fila $row.");
            }
            $marker = (int) $marker;
            if ($foundTotal) {
                throw new InvalidArgumentException('Hay filas después del total general.');
            }
            if ($marker === 0) {
                if ($client !== null) {
                    throw new InvalidArgumentException("Falta el total de cliente antes de la fila $row.");
                }
                $heading = cobranzaTexto($sheet->getCell('A' . $row)->getValue(), 356, $row, true);
                if (!preg_match('/^(.+?)\s+-\s+(.+)$/u', $heading, $parts)) {
                    throw new InvalidArgumentException("Cliente inválido en la fila $row.");
                }
                $client = [cobranzaTexto($parts[1], 100, $row, true), cobranzaTexto($parts[2], 255, $row, true)];
                $subtotal = array_fill(0, 6, 0);
            } elseif ($marker === 1) {
                if ($client === null) {
                    throw new InvalidArgumentException("Documento sin cliente en la fila $row.");
                }
                $amounts = [];
                foreach ($columns as $index => $column) {
                    $amounts[$index] = cobranzaCentimos($sheet->getCell($column . $row)->getValue(), $row);
                    $subtotal[$index] += $amounts[$index];
                    $total[$index] += $amounts[$index];
                }
                $rate = $sheet->getCell('P' . $row)->getValue();
                if ($rate !== null && $rate !== '' && (!is_numeric($rate) || !is_finite((float) $rate) || (float) $rate < 0 || (float) $rate > 99999999)) {
                    throw new InvalidArgumentException("Tipo de cambio inválido en la fila $row.");
                }
                $rows[] = [
                    $row, $client[0], $client[1],
                    cobranzaFecha($sheet->getCell('A' . $row)->getValue(), true, $row),
                    cobranzaFecha($sheet->getCell('B' . $row)->getValue(), false, $row),
                    cobranzaFecha($sheet->getCell('D' . $row)->getValue(), false, $row),
                    cobranzaFecha($sheet->getCell('F' . $row)->getValue(), false, $row),
                    cobranzaFecha($sheet->getCell('H' . $row)->getValue(), true, $row),
                    cobranzaTexto($sheet->getCell('J' . $row)->getValue(), 150, $row, true),
                    cobranzaTexto($sheet->getCell('K' . $row)->getValue(), 150, $row),
                    cobranzaTexto($sheet->getCell('L' . $row)->getValue(), 150, $row),
                    cobranzaTexto($sheet->getCell('M' . $row)->getValue(), 150, $row),
                    cobranzaTexto($sheet->getCell('N' . $row)->getValue(), 255, $row),
                    cobranzaTexto($sheet->getCell('O' . $row)->getValue(), 255, $row),
                    $rate === null || $rate === '' ? null : number_format((float) $rate, 4, '.', ''),
                    ...array_map('cobranzaDecimal', $amounts),
                ];
            } elseif ($marker === 2 || $marker === 4) {
                if (($marker === 2 && $client === null) || ($marker === 4 && $client !== null)) {
                    throw new InvalidArgumentException("Total inesperado en la fila $row.");
                }
                foreach ($columns as $index => $column) {
                    $expected = cobranzaCentimos($sheet->getCell($column . $row)->getValue(), $row);
                    if ($expected !== ($marker === 2 ? $subtotal[$index] : $total[$index])) {
                        throw new InvalidArgumentException("Los importes no coinciden con el total de la fila $row.");
                    }
                }
                if ($marker === 2) {
                    $client = null;
                } else {
                    $foundTotal = true;
                }
            } elseif ($client !== null) {
                throw new InvalidArgumentException("Falta el total del cliente antes de la fila $row.");
            }
        }
        if (!$foundTotal || !$rows) {
            throw new InvalidArgumentException('El reporte no contiene documentos o un total general válido.');
        }
        $filename = cobranzaTexto(basename(str_replace('\\', '/', (string) $file['name'])), 255, 0, true);
        $latest = $db->query('SELECT MAX(id) FROM cobranzas_importaciones')->fetchColumn();
        return ['archivo' => $filename, 'huella' => $hash, 'desde' => $from, 'hasta' => $to, 'filas' => $rows, 'base' => $latest === null ? null : (int) $latest];
    } finally {
        $spreadsheet->disconnectWorksheets();
    }
}

function aplicarCobranzas(PDO $db, array $prepared, int $userId): int
{
    $lock = $db->query("SELECT GET_LOCK('smart_business_cobranzas_importacion', 10)")->fetchColumn();
    if ((int) $lock !== 1) {
        throw new RuntimeException('No se pudo obtener el bloqueo de importación.');
    }
    try {
        $latest = $db->query('SELECT MAX(id) FROM cobranzas_importaciones')->fetchColumn();
        $latestId = $latest === null ? null : (int) $latest;
        if ($latestId !== $prepared['base']) {
            throw new InvalidArgumentException('La cartera cambió desde la revisión. Vuelve a subir el reporte para compararlo con la carga actual.');
        }
        if ($latestId !== null) {
            $previous = $db->prepare('SELECT desde, hasta FROM cobranzas_importaciones WHERE id = ?');
            $previous->execute([$latestId]);
            $range = $previous->fetch();
            if ($range === false || $prepared['desde'] > $range['desde'] || $prepared['hasta'] < $range['hasta']) {
                throw new InvalidArgumentException('El rango del reporte debe cubrir el rango de la carga anterior. Genera un reporte completo y vuelve a subirlo.');
            }
        }
        $duplicate = $db->prepare('SELECT id FROM cobranzas_importaciones WHERE huella = ?');
        $duplicate->execute([$prepared['huella']]);
        if ($duplicate->fetchColumn() !== false) {
            throw new InvalidArgumentException('Este archivo ya fue importado. Puedes consultarlo en el historial.');
        }
        $db->beginTransaction();
        try {
            $statement = $db->prepare('INSERT INTO cobranzas_importaciones (archivo, huella, desde, hasta, registros, usuario_id) VALUES (?, ?, ?, ?, ?, ?)');
            $statement->execute([$prepared['archivo'], $prepared['huella'], $prepared['desde'], $prepared['hasta'], count($prepared['filas']), $userId]);
            $id = (int) $db->lastInsertId();
            $statement = $db->prepare('INSERT INTO cobranzas_documentos (importacion_id, fila, cliente_codigo, cliente_nombre, emision, recepcion, vencimiento_documento, eta, vencimiento, documento, orden, master, house, orden_compra, referencia, tipo_cambio, cargo_pen, abono_pen, saldo_pen, cargo_usd, abono_usd, saldo_usd) VALUES (' . implode(', ', array_fill(0, 22, '?')) . ')');
            foreach ($prepared['filas'] as $data) {
                $statement->execute([$id, ...$data]);
            }
            $db->commit();
        } catch (PDOException $exception) {
            $db->rollBack();
            throw $exception;
        }
        return $id;
    } finally {
        $db->query("SELECT RELEASE_LOCK('smart_business_cobranzas_importacion')");
    }
}
