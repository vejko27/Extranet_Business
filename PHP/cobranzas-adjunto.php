<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/cobranzas-adjuntos.php';
exigirPermiso('Cobranzas', 'ver');

$id = $_GET['id'] ?? null;
$view = $_GET['vista'] ?? '';
if (!is_string($id) || !ctype_digit($id) || (int) $id < 1 || !is_string($view) || !in_array($view, ['', '1'], true)) {
    http_response_code(400);
    exit('Adjunto no válido.');
}

try {
    $statement = $db->prepare('SELECT a.nombre, a.tipo, a.contenido FROM cobranzas_adjuntos a
        WHERE a.id = ? AND EXISTS (SELECT 1 FROM cobranzas_observacion_adjuntos l WHERE l.adjunto_id = a.id)');
    $statement->execute([(int) $id]);
    $attachment = $statement->fetch();
} catch (PDOException $exception) {
    error_log('Smart Business descarga de adjunto de cobranzas: ' . $exception->getMessage());
    http_response_code(503);
    exit('No fue posible consultar el adjunto.');
}
if (!$attachment) {
    http_response_code(404);
    exit('Adjunto no encontrado.');
}

header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

if ($view === '1') {
    header("Content-Security-Policy: sandbox; default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'");
    if ($attachment['tipo'] === 'pdf') {
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="adjunto.pdf"');
        echo $attachment['contenido'];
        exit;
    }
    $name = htmlspecialchars($attachment['nombre'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><title>' . $name . '</title>'
        . '<style>body{font:14px/1.5 system-ui,sans-serif;max-width:860px;margin:24px auto;padding:0 16px;color:#1f2d33}'
        . 'dl{display:grid;grid-template-columns:90px 1fr;gap:4px 12px;padding:12px;background:#f3f7f8;border-radius:8px}dt{font-weight:700}dd{margin:0;overflow-wrap:anywhere}'
        . 'pre{white-space:pre-wrap;overflow-wrap:anywhere;font:inherit}</style></head><body><h1>' . $name . '</h1>';
    if ($attachment['tipo'] === 'eml') {
        $mail = leerCorreoCobranzas($attachment['contenido']);
        echo '<dl>';
        foreach ($mail['campos'] as $label => $value) {
            echo '<dt>' . $label . '</dt><dd>' . htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</dd>';
        }
        if ($mail['adjuntos']) {
            echo '<dt>Adjuntos</dt><dd>' . htmlspecialchars(implode(', ', $mail['adjuntos']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</dd>';
        }
        echo '</dl><pre>' . htmlspecialchars($mail['cuerpo'] !== '' ? $mail['cuerpo'] : '(El correo no tiene contenido de texto.)', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</pre>';
    } else {
        echo '<p>La vista previa no está disponible para archivos .msg. Descarga el archivo para abrirlo en Outlook.</p>';
    }
    echo '</body></html>';
    exit;
}

$fallback = preg_replace('/[^A-Za-z0-9._-]+/', '_', $attachment['nombre']) ?: 'adjunto';
header('Content-Type: application/octet-stream');
header('Content-Length: ' . strlen($attachment['contenido']));
header('Content-Disposition: attachment; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode($attachment['nombre']));
echo $attachment['contenido'];
