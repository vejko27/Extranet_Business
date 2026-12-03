<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
if ((int) $_SESSION['rol_id'] !== 1) {
    http_response_code(403);
    exit('Acceso denegado.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    if (!validCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        echo json_encode(['error' => 'La sesión ha caducado o la solicitud no es válida. Recarga la página.']);
        exit;
    }
    $upload = $_FILES['archivo'] ?? null;
    if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['error' => 'No se pudo recibir el PDF. Comprueba los límites de carga del servidor.']);
        exit;
    }
    $path = is_string($upload['tmp_name'] ?? null) ? $upload['tmp_name'] : '';
    $name = is_string($upload['name'] ?? null) ? $upload['name'] : '';
    $size = is_int($upload['size'] ?? null) ? $upload['size'] : 0;
    if (!is_uploaded_file($path) || $size < 1 || $size > 15 * 1024 * 1024
        || strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'pdf'
        || (new finfo(FILEINFO_MIME_TYPE))->file($path) !== 'application/pdf'
    ) {
        http_response_code(400);
        echo json_encode(['error' => 'Selecciona un PDF válido de hasta 15 MB.']);
        exit;
    }
    session_write_close();
    set_time_limit(300);
    require __DIR__ . '/lector-pdf-funciones.php';
    try {
        echo json_encode(leerNombrePdf($path), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    } catch (RuntimeException $exception) {
        error_log('Smart Business lector PDF: ' . $exception->getMessage());
        http_response_code(422);
        echo json_encode(['error' => $exception->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

require __DIR__ . '/layout.php';
portalStart('Lector de PDFs sin Nombre');
?>
<h1>Lector de PDFs sin Nombre</h1>
<p>Selecciona tus PDF para buscar un nombre en su contenido. Revisa y modifica cada propuesta antes de descargar una copia; los originales no se cambian.</p>
<div class="card">
    <form id="lector-pdf-form" class="lector-form">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <div class="lector-selectores">
            <label for="lector-archivos">Seleccionar archivos PDF
                <input id="lector-archivos" type="file" accept=".pdf,application/pdf" multiple>
            </label>
            <label for="lector-carpeta">Seleccionar carpeta
                <input id="lector-carpeta" type="file" webkitdirectory multiple aria-describedby="lector-carpeta-ayuda">
            </label>
        </div>
        <p class="muted" id="lector-carpeta-ayuda">Puedes seleccionar archivos, una carpeta o ambos. Se incluyen los PDF de las subcarpetas y se omiten los demás archivos.</p>
        <p class="notice error" id="lector-carpeta-incompatible" hidden>Tu navegador no admite la selección de carpetas. Selecciona los archivos PDF individualmente.</p>
        <p class="muted">Máximo 15 MB por archivo. Se revisan hasta las primeras tres páginas. El reconocimiento puede equivocarse, especialmente con escaneos de baja calidad. Los archivos se procesan temporalmente en el servidor.</p>
        <p class="notice error" id="lector-form-error" role="alert" hidden></p>
        <button type="submit">Analizar documentos</button>
    </form>
    <noscript><p class="notice error">Activa JavaScript para analizar y descargar los documentos.</p></noscript>
</div>
<section class="card" id="lector-resultados" hidden aria-labelledby="lector-resultados-titulo">
    <h2 id="lector-resultados-titulo">Revisar nombres</h2>
    <p id="lector-estado" role="status" aria-live="polite"></p>
    <div id="lector-lista"></div>
</section>
<script src="../Desarrollos_JS/lector-pdf.js?v=<?= filemtime(dirname(__DIR__) . '/Desarrollos_JS/lector-pdf.js') ?>" defer></script>
<?php portalEnd(); ?>
