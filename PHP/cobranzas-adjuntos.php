<?php
declare(strict_types=1);

const COBRANZAS_ADJUNTO_MAX_BYTES = 10 * 1024 * 1024;
const COBRANZAS_ADJUNTOS_MAX = 5;

function adjuntoCobranzasValido(string $name, string $content): array
{
    $name = trim(basename(str_replace('\\', '/', $name)));
    if ($name === '' || mb_strlen($name, 'UTF-8') > 255 || preg_match('/[\x00-\x1f\x7f]/', $name)) {
        throw new InvalidArgumentException('El nombre del archivo adjunto no es válido.');
    }
    $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $size = strlen($content);
    if ($size < 1 || $size > COBRANZAS_ADJUNTO_MAX_BYTES) {
        throw new InvalidArgumentException('Cada adjunto debe pesar hasta 10 MB.');
    }
    $valid = match ($extension) {
        'pdf' => strncmp($content, '%PDF-', 5) === 0,
        'msg' => strncmp($content, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1", 8) === 0,
        'eml' => !str_contains(substr($content, 0, 8192), "\0")
            && preg_match('/^(From|Received|Return-Path|Delivered-To|Date|Subject|To|MIME-Version|Message-ID|X-[A-Za-z-]+):/mi', substr($content, 0, 8192)) === 1,
        default => false,
    };
    if (!$valid) {
        throw new InvalidArgumentException('Los adjuntos deben ser correos válidos (.eml o .msg) o PDF.');
    }
    return ['nombre' => $name, 'tipo' => $extension, 'contenido' => $content];
}

function adjuntosSubidosCobranzas(mixed $files): array
{
    if (!is_array($files) || !isset($files['name'], $files['tmp_name'], $files['error'], $files['size'])
        || !is_array($files['name']) || !is_array($files['tmp_name']) || !is_array($files['error']) || !is_array($files['size'])
    ) {
        return [];
    }
    $attachments = [];
    foreach ($files['name'] as $index => $name) {
        $error = $files['error'][$index] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $tmp = $files['tmp_name'][$index] ?? null;
        if (count($attachments) >= COBRANZAS_ADJUNTOS_MAX) {
            throw new InvalidArgumentException('Puedes adjuntar hasta ' . COBRANZAS_ADJUNTOS_MAX . ' archivos por observación.');
        }
        if ($error !== UPLOAD_ERR_OK || !is_string($name) || !is_string($tmp) || !is_uploaded_file($tmp)) {
            throw new InvalidArgumentException('Un adjunto no se recibió correctamente o supera el tamaño permitido (10 MB).');
        }
        $content = file_get_contents($tmp);
        if ($content === false) {
            throw new RuntimeException('No se pudo leer el archivo subido.');
        }
        $attachments[] = adjuntoCobranzasValido($name, $content);
    }
    return $attachments;
}

function tamanoAdjuntoCobranzas(int $bytes): string
{
    return $bytes >= 1048576 ? number_format($bytes / 1048576, 1) . ' MB' : max(1, (int) round($bytes / 1024)) . ' KB';
}

function decodificarCabeceraCorreoCobranzas(string $value): string
{
    $decoded = function_exists('iconv_mime_decode') ? @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8') : false;
    return trim($decoded !== false ? $decoded : mb_decode_mimeheader($value));
}

function separarCorreoCobranzas(string $raw): array
{
    $parts = preg_split('/\R\R/', $raw, 2);
    $headers = [];
    foreach (preg_split('/\R/', preg_replace('/\R[ \t]+/', ' ', $parts[0])) as $line) {
        if (preg_match('/\A([A-Za-z0-9-]+):\s*(.*)\z/s', $line, $match)) {
            $headers[strtolower($match[1])] ??= $match[2];
        }
    }
    return [$headers, $parts[1] ?? ''];
}

function parametroCorreoCobranzas(string $header, string $name): ?string
{
    if (preg_match('/;\s*' . $name . '\s*=\s*(?:"([^"]*)"|([^;\s]*))/i', $header, $match)) {
        return $match[1] !== '' ? $match[1] : ($match[2] ?? null);
    }
    return null;
}

function recorrerCorreoCobranzas(array $headers, string $body, array &$result, int $depth = 0): void
{
    $type = strtolower(trim(explode(';', $headers['content-type'] ?? 'text/plain')[0]));
    if (str_starts_with($type, 'multipart/') && $depth < 5) {
        $boundary = parametroCorreoCobranzas($headers['content-type'] ?? '', 'boundary');
        if ($boundary === null || $boundary === '') {
            return;
        }
        foreach (explode('--' . $boundary, $body) as $index => $section) {
            if ($index === 0 || str_starts_with($section, '--')) {
                continue;
            }
            [$childHeaders, $childBody] = separarCorreoCobranzas(ltrim($section, "\r\n"));
            recorrerCorreoCobranzas($childHeaders, $childBody, $result, $depth + 1);
        }
        return;
    }
    $disposition = $headers['content-disposition'] ?? '';
    $filename = parametroCorreoCobranzas($disposition, 'filename') ?? parametroCorreoCobranzas($headers['content-type'] ?? '', 'name');
    if ($filename !== null || stripos($disposition, 'attachment') === 0) {
        $result['adjuntos'][] = decodificarCabeceraCorreoCobranzas($filename ?? 'sin nombre');
        return;
    }
    if (!in_array($type, ['text/plain', 'text/html'], true)) {
        return;
    }
    $encoding = strtolower(trim($headers['content-transfer-encoding'] ?? ''));
    $content = $encoding === 'base64' ? (string) base64_decode($body) : ($encoding === 'quoted-printable' ? quoted_printable_decode($body) : $body);
    $charset = strtoupper(parametroCorreoCobranzas($headers['content-type'] ?? '', 'charset') ?? 'UTF-8');
    if ($charset !== 'UTF-8' && in_array($charset, array_map('strtoupper', mb_list_encodings()), true)) {
        $content = mb_convert_encoding($content, 'UTF-8', $charset);
    } else {
        $content = mb_convert_encoding($content, 'UTF-8', 'UTF-8');
    }
    if ($type === 'text/html') {
        $content = html_entity_decode(strip_tags(preg_replace(['/<(script|style)\b.*?<\/\1>/is', '/<br\s*\/?>|<\/p>|<\/div>/i'], ['', "\n"], $content)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $result['html'] ??= $content;
    } else {
        $result['texto'] ??= $content;
    }
}

function leerCorreoCobranzas(string $raw): array
{
    [$headers, $body] = separarCorreoCobranzas($raw);
    $result = ['adjuntos' => []];
    recorrerCorreoCobranzas($headers, $body, $result);
    $fields = [];
    foreach (['De' => 'from', 'Para' => 'to', 'Cc' => 'cc', 'Fecha' => 'date', 'Asunto' => 'subject'] as $label => $key) {
        if (isset($headers[$key]) && $headers[$key] !== '') {
            $fields[$label] = decodificarCabeceraCorreoCobranzas($headers[$key]);
        }
    }
    $text = trim($result['texto'] ?? $result['html'] ?? '');
    return ['campos' => $fields, 'cuerpo' => mb_substr($text, 0, 100000), 'adjuntos' => $result['adjuntos']];
}
