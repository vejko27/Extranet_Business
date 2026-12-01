<?php
declare(strict_types=1);

function personalArchivo(array $file, int $maxBytes, bool $pdf): array
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)
        || !is_uploaded_file($file['tmp_name']) || !is_int($file['size'] ?? null)
        || $file['size'] < 1 || $file['size'] > $maxBytes
    ) {
        throw new InvalidArgumentException('El archivo no se recibió correctamente o supera el tamaño permitido.');
    }
    $type = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $allowed = $pdf ? ['application/pdf', 'image/jpeg', 'image/png'] : ['image/jpeg', 'image/png'];
    if (!is_string($type) || !in_array($type, $allowed, true)) {
        throw new InvalidArgumentException('Formato no permitido. Usa ' . ($pdf ? 'PDF, ' : '') . 'JPG o PNG.');
    }
    if ($type !== 'application/pdf' && @getimagesize($file['tmp_name']) === false) {
        throw new InvalidArgumentException('La imagen no es válida.');
    }
    $content = file_get_contents($file['tmp_name']);
    if ($content === false) {
        throw new RuntimeException('No se pudo leer el archivo subido.');
    }
    if ($type === 'application/pdf' && strncmp($content, '%PDF-', 5) !== 0) {
        throw new InvalidArgumentException('El PDF no es válido.');
    }
    return ['tipo' => $type, 'contenido' => $content];
}
