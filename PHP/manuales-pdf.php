<?php
declare(strict_types=1);

function binarioPoppler(string $programa): string
{
    $directory = getenv('SMART_BUSINESS_POPPLER_DIR');
    if (!is_string($directory) || $directory === '') {
        $configPath = PHP_OS_FAMILY === 'Windows'
            ? 'C:\\xampp\\private\\smart-business-poppler.php'
            : '/etc/smart-business/smart-business-poppler.php';
        $directory = is_file($configPath) ? require $configPath : (PHP_OS_FAMILY === 'Windows' ? '' : '/usr/bin');
    }
    if (!is_string($directory) || $directory === '') {
        throw new RuntimeException('Falta configurar la ubicación de Poppler.');
    }
    $binary = rtrim($directory, '\\/') . DIRECTORY_SEPARATOR . $programa . (PHP_OS_FAMILY === 'Windows' ? '.exe' : '');
    if (!is_file($binary)) {
        throw new RuntimeException('No se encuentra el programa Poppler: ' . $programa);
    }
    return $binary;
}

function ejecutarPoppler(string $pdf, string $programa, array $argumentos): string
{
    $binary = binarioPoppler($programa);

    $files = [];
    try {
        foreach (['pdf', 'out', 'err'] as $name) {
            $path = tempnam(sys_get_temp_dir(), 'sbpdf-');
            if ($path === false) {
                throw new RuntimeException('No se pudo crear un archivo temporal para el visor.');
            }
            $files[$name] = $path;
        }
        if (file_put_contents($files['pdf'], $pdf) !== strlen($pdf)) {
            throw new RuntimeException('No se pudo preparar el PDF para el visor.');
        }
        $command = array_merge([$binary], $argumentos, [$files['pdf']]);
        $pipes = [];
        $process = proc_open($command, [
            0 => ['pipe', 'r'],
            1 => ['file', $files['out'], 'wb'],
            2 => ['file', $files['err'], 'wb'],
        ], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            throw new RuntimeException('No se pudo iniciar el conversor PDF.');
        }
        fclose($pipes[0]);
        $deadline = microtime(true) + 60;
        do {
            $status = proc_get_status($process);
            if (!$status['running']) {
                break;
            }
            if (microtime(true) >= $deadline) {
                proc_terminate($process);
                proc_close($process);
                throw new RuntimeException('El conversor PDF excedió el tiempo permitido.');
            }
            usleep(50000);
        } while (true);
        proc_close($process);
        if ($status['exitcode'] !== 0) {
            $details = file_get_contents($files['err']);
            throw new RuntimeException('Falló el conversor PDF: ' . ($details === false ? 'sin detalles' : trim($details)));
        }
        $output = file_get_contents($files['out']);
        if ($output === false || $output === '') {
            throw new RuntimeException('El conversor PDF no produjo resultados.');
        }
        return $output;
    } finally {
        foreach ($files as $path) {
            if (is_file($path) && !unlink($path)) {
                error_log('Smart Business visor: no se pudo eliminar un archivo temporal.');
            }
        }
    }
}

function paginasManual(string $pdf): int
{
    $info = ejecutarPoppler($pdf, 'pdfinfo', []);
    if (!preg_match('/^Pages:\s*(\d+)\s*$/m', $info, $matches) || (int) $matches[1] < 1) {
        throw new RuntimeException('No se pudo determinar el número de páginas del PDF.');
    }
    return (int) $matches[1];
}
