<?php
declare(strict_types=1);

require __DIR__ . '/session.php';
require __DIR__ . '/database.php';
require __DIR__ . '/sesiones-monitoreo.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método no permitido.');
}
if (!validCsrfToken($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('La sesión del formulario ha caducado. Vuelve a cargar la página.');
}

$trackingError = false;
if (isset($_SESSION['monitoreo_id'], $_SESSION['monitoreo_token'], $_SESSION['id_usuario'])
    && is_int($_SESSION['monitoreo_id']) && is_string($_SESSION['monitoreo_token'])
) {
    try {
        cerrarSesionMonitoreada(
            database(), $_SESSION['monitoreo_id'], (int) $_SESSION['id_usuario'], $_SESSION['monitoreo_token']
        );
    } catch (PDOException | RuntimeException $exception) {
        error_log('Smart Business cierre de sesión: ' . $exception->getMessage());
        $trackingError = true;
    }
}
$_SESSION = [];
$params = session_get_cookie_params();
setcookie(session_name(), '', [
    'expires' => time() - 3600,
    'path' => $params['path'],
    'domain' => $params['domain'],
    'secure' => $params['secure'],
    'httponly' => $params['httponly'],
    'samesite' => $params['samesite'],
]);
session_destroy();
if ($trackingError) {
    http_response_code(503);
    exit('Se cerró la sesión local, pero no se pudo actualizar el monitoreo. Contacta al administrador.');
}
header('Location: ../index.php', true, 303);
exit;
