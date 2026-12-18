<?php
declare(strict_types=1);

require_once __DIR__ . '/manuales-pdf.php';

function sugerirNombrePdf(string $texto): array
{
    if (preg_match('/\bmovimientos\b/iu', $texto)
        && preg_match('/\bfecha\b/iu', $texto)
        && preg_match('/\b(?:operaci[oó]n|transacci[oó]n|cargo|abono|importe)\b/iu', $texto)
    ) {
        $nombre = 'Movimientos_bancarios';
        $fecha = '(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})';
        if (preg_match('/\b(?:per[ií]odo|desde)\b[^\r\n]*?' . $fecha . '[ \t]*(?:al|a|hasta|[-–—])[ \t]*' . $fecha . '/iu', $texto, $datos)
            && checkdate((int) $datos[2], (int) $datos[1], (int) $datos[3])
            && checkdate((int) $datos[5], (int) $datos[4], (int) $datos[6])
        ) {
            $desde = sprintf('%04d-%02d-%02d', $datos[3], $datos[2], $datos[1]);
            $hasta = sprintf('%04d-%02d-%02d', $datos[6], $datos[5], $datos[4]);
            if ($desde <= $hasta) {
                $nombre .= substr($desde, 0, 7) === substr($hasta, 0, 7)
                    ? '_' . substr($desde, 0, 7)
                    : '_' . $desde . '_a_' . $hasta;
                return ['nombre' => $nombre . '.pdf', 'detalle' => 'Se detectaron posibles movimientos bancarios y un período explícito. Verifica la propuesta.'];
            }
        }
        return ['nombre' => $nombre . '.pdf', 'detalle' => 'Se detectaron posibles movimientos bancarios, pero no un período explícito. Revisa y completa el nombre.'];
    }

    if (preg_match('/\b([FB]\d{3})\s*[-–—]\s*(\d{3,12})\b/iu', $texto, $match)) {
        $serie = strtoupper($match[1]);
        $tipo = $serie[0] === 'F' ? 'Factura' : 'Boleta';
        return ['nombre' => $tipo . '_' . $serie . '-' . $match[2] . '.pdf', 'detalle' => 'Número detectado: ' . $serie . '-' . $match[2] . '. Verifica que corresponda al documento.'];
    }

    if (preg_match('/\breporte\s+de\s+ocurrencias\b/iu', $texto)) {
        $nombre = 'Reporte_de_ocurrencias';
        if (preg_match('/\bfecha[ \t]*:[ \t]*(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})[^\r\n]*?\bN[ \t]*[°º.\'’][ \t]*:?[ \t]*(\d{1,12})\b/iu', $texto, $datos)
            && checkdate((int) $datos[2], (int) $datos[1], (int) $datos[3])
        ) {
            $nombre .= sprintf('_%04d-%02d-%02d_N%s', $datos[3], $datos[2], $datos[1], $datos[4]);
            return ['nombre' => $nombre . '.pdf', 'detalle' => 'Se detectaron el tipo de reporte, la fecha y el número. Verifica que correspondan al documento.'];
        }
        return ['nombre' => $nombre . '.pdf', 'detalle' => 'Se detectó un reporte de ocurrencias. Revisa y completa el nombre si es necesario.'];
    }

    $tipos = [
        '/\b(?:factura|invoice)\b/iu' => 'Factura',
        '/\bboleta\b/iu' => 'Boleta',
        '/\bgu[ií]a\s+de\s+remisi[oó]n\b/iu' => 'Guia_de_remision',
        '/\b(?:cotizaci[oó]n|quotation)\b/iu' => 'Cotizacion',
        '/\b(?:orden\s+de\s+compra|purchase\s+order)\b/iu' => 'Orden_de_compra',
    ];
    foreach ($tipos as $patron => $tipo) {
        if (preg_match($patron, $texto)) {
            return ['nombre' => $tipo . '.pdf', 'detalle' => 'Se detectó el tipo de documento, pero no un número de factura o boleta. Completa el nombre.'];
        }
    }
    if (preg_match('/^[ \t]*(?:asunto|t[ií]tulo)[ \t]*:[ \t]*([^\r\n]{5,100})/imu', $texto, $match)) {
        $titulo = trim($match[1]);
        if (preg_match('/\p{L}{2,}.*\p{L}{2,}/u', $titulo)) {
            $titulo = preg_replace('/[^\p{L}\p{N}]+/u', '_', $titulo);
            $titulo = trim(mb_substr($titulo, 0, 80), '_');
            if ($titulo !== '') {
                return ['nombre' => $titulo . '.pdf', 'detalle' => 'Propuesta basada en el asunto o título detectado. Verifica que describa el documento.'];
            }
        }
    }
    return ['nombre' => '', 'detalle' => 'No se encontró un nombre confiable. Ingresa uno manualmente.'];
}

function normalizarNumerosOcrPdf(string $texto): string
{
    return preg_replace_callback(
        '/\b(factura|boleta)([ \t:]*)((?:F|B))([0-9OIL]{3})([ \t]*[-–—][ \t]*)([0-9OIL]{3,12})\b/iu',
        static function (array $match): string {
            $tipo = mb_strtolower($match[1]);
            if (($tipo === 'factura' && strtoupper($match[3]) !== 'F')
                || ($tipo === 'boleta' && strtoupper($match[3]) !== 'B')) {
                return $match[0];
            }
            return $match[1] . $match[2] . strtoupper($match[3])
                . strtr(strtoupper($match[4]), ['O' => '0', 'I' => '1', 'L' => '1'])
                . $match[5] . strtr(strtoupper($match[6]), ['O' => '0', 'I' => '1', 'L' => '1']);
        },
        $texto
    );
}

function ejecutarLectorPdf(array $comando, int $limite = 60): string
{
    $files = [];
    try {
        foreach (['out', 'err'] as $name) {
            $path = tempnam(sys_get_temp_dir(), 'sblec-');
            if ($path === false) {
                throw new RuntimeException('No se pudo crear un archivo temporal.');
            }
            $files[$name] = $path;
        }
        $pipes = [];
        $process = proc_open($comando, [
            0 => ['pipe', 'r'],
            1 => ['file', $files['out'], 'wb'],
            2 => ['file', $files['err'], 'wb'],
        ], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            throw new RuntimeException('No se pudo iniciar el lector de PDF.');
        }
        fclose($pipes[0]);
        $deadline = microtime(true) + $limite;
        do {
            $status = proc_get_status($process);
            if (!$status['running']) {
                break;
            }
            if (microtime(true) >= $deadline) {
                proc_terminate($process);
                proc_close($process);
                throw new RuntimeException('La lectura excedió el tiempo permitido.');
            }
            usleep(50000);
        } while (true);
        proc_close($process);
        if ($status['exitcode'] !== 0) {
            error_log('Smart Business lector PDF: un programa de lectura terminó con error.');
            throw new RuntimeException('No se pudo leer el documento. Comprueba que no esté dañado o protegido y que OCR esté configurado.');
        }
        if (filesize($files['out']) > 10 * 1024 * 1024) {
            throw new RuntimeException('El texto extraído es demasiado grande.');
        }
        $output = file_get_contents($files['out']);
        if ($output === false) {
            throw new RuntimeException('No se pudo leer el resultado del procesamiento.');
        }
        return $output;
    } finally {
        foreach ($files as $path) {
            if (is_file($path) && !unlink($path)) {
                error_log('Smart Business lector PDF: no se pudo eliminar un archivo temporal.');
            }
        }
    }
}

function binarioTesseract(): string
{
    $binary = getenv('SMART_BUSINESS_TESSERACT');
    if (!is_string($binary) || $binary === '') {
        $binary = PHP_OS_FAMILY === 'Windows'
            ? 'C:\\Program Files\\Tesseract-OCR\\tesseract.exe'
            : '/usr/bin/tesseract';
    }
    if (!is_file($binary)) {
        throw new RuntimeException('Falta instalar o configurar Tesseract OCR para leer documentos escaneados.');
    }
    return $binary;
}

function reconocerPaginaPdf(string $pdf, int $page): string
{
    $binary = binarioTesseract();
    $image = ejecutarPoppler($pdf, 'pdftoppm', ['-f', (string) $page, '-l', (string) $page, '-scale-to', '2000', '-singlefile', '-png']);
    $path = tempnam(sys_get_temp_dir(), 'sblec-img-');
    if ($path === false) {
        throw new RuntimeException('No se pudo crear la imagen temporal para OCR.');
    }
    try {
        if (file_put_contents($path, $image) !== strlen($image)) {
            throw new RuntimeException('No se pudo preparar la imagen para OCR.');
        }
        $command = [$binary, $path, 'stdout', '-l', 'spa'];
        $dataDir = getenv('SMART_BUSINESS_TESSDATA_DIR');
        if ((!is_string($dataDir) || $dataDir === '') && PHP_OS_FAMILY === 'Windows'
            && is_dir('C:\\xampp\\private\\smart-business-tessdata')
        ) {
            $dataDir = 'C:\\xampp\\private\\smart-business-tessdata';
        }
        if (is_string($dataDir) && $dataDir !== '') {
            $command[] = '--tessdata-dir';
            $command[] = $dataDir;
        }
        return ejecutarLectorPdf($command);
    } finally {
        if (is_file($path) && !unlink($path)) {
            error_log('Smart Business lector PDF: no se pudo eliminar una imagen temporal.');
        }
    }
}

function leerNombrePdf(string $path): array
{
    $pdf = file_get_contents($path);
    if ($pdf === false) {
        throw new RuntimeException('No se pudo leer el archivo recibido.');
    }
    $pages = min(paginasManual($pdf), 3);
    $texto = ejecutarLectorPdf([binarioPoppler('pdftotext'), '-f', '1', '-l', (string) $pages, '-layout', $path, '-']);
    $suggestion = sugerirNombrePdf($texto);
    if (preg_match('/^(?:Factura|Boleta)_[FB]\d{3}-\d+\.pdf$/', $suggestion['nombre'])) {
        return $suggestion;
    }
    for ($page = 1; $page <= $pages; $page++) {
        $texto .= "\n" . normalizarNumerosOcrPdf(reconocerPaginaPdf($pdf, $page));
        $suggestion = sugerirNombrePdf($texto);
        if (preg_match('/^(?:Factura|Boleta)_[FB]\d{3}-\d+\.pdf$/', $suggestion['nombre'])) {
            break;
        }
    }
    return $suggestion;
}
