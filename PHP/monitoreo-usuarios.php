<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';

if ((int) $_SESSION['rol_id'] !== 1) {
    http_response_code(403);
    exit('Acceso denegado.');
}

$notice = $_SESSION['monitoreo_notice'] ?? '';
unset($_SESSION['monitoreo_notice']);
$error = '';

try {
    limpiarSesionesExpiradas($db);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!validCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            exit('La sesión del formulario ha caducado. Vuelve a cargar la página.');
        }
        $idInput = $_POST['id'] ?? null;
        if (!is_string($idInput) || !ctype_digit($idInput) || (int) $idInput <= 0
            || (int) $idInput === $_SESSION['monitoreo_id']
        ) {
            http_response_code(400);
            exit('Selecciona otra sesión válida.');
        }
        if (!revocarSesionMonitoreada($db, (int) $idInput, $_SESSION['monitoreo_id'])) {
            $error = 'La sesión ya no está disponible. Actualiza la lista.';
        } else {
            $_SESSION['monitoreo_notice'] = 'Sesión cerrada. Se bloqueará su próxima solicitud.';
            header('Location: monitoreo-usuarios.php', true, 303);
            exit;
        }
    } elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        http_response_code(405);
        header('Allow: GET, POST');
        exit('Método no permitido.');
    }

    $sessions = listarSesionesMonitoreadas($db);
} catch (PDOException $exception) {
    error_log('Smart Business monitoreo de usuarios: ' . $exception->getMessage());
    http_response_code(503);
    exit('No fue posible consultar las sesiones. Contacta al administrador.');
}

portalStart('Monitoreo de Usuarios');
?>
<?php if ($notice !== ''): ?><p class="notice" role="status"><?= e($notice) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
<section class="card clients-card">
    <h1>Monitoreo de Usuarios</h1>
    <p>Sesiones con actividad en las últimas dos horas. Una sesión puede seguir apareciendo después de cerrar el navegador, hasta que caduque.</p>
    <p>Las sesiones que ya estaban abiertas cuando se instaló el monitoreo aparecen después de que sus usuarios vuelvan a navegar o inicien sesión. Usa «Actualizar lista» para ver los cambios. Las horas corresponden a Perú.</p>
    <p>La IP corresponde a la dirección recibida al iniciar sesión, o en la primera actividad después de instalar el monitoreo. Puede ser la de un proxy y no identifica por sí sola a un intruso.</p>
    <p>Al cerrar otra sesión se impedirá su próxima solicitud; una operación ya iniciada podría terminar. Si sospechas que una contraseña fue comprometida, cámbiala.</p>
    <p><a class="button button-secondary" href="monitoreo-usuarios.php">Actualizar lista</a></p>
    <?php if (!$sessions): ?>
        <p class="muted">No hay sesiones registradas.</p>
    <?php else: ?>
    <div class="table-wrap">
        <table class="clients-table">
            <thead><tr><th scope="col">Usuario</th><th scope="col">Rol</th><th scope="col">IP al ingresar</th><th scope="col">Inicio</th><th scope="col">Última actividad</th><th scope="col">Acción</th></tr></thead>
            <tbody>
            <?php foreach ($sessions as $session): ?>
                <tr>
                    <td data-label="Usuario"><?= e($session['nombre']) ?> (<?= e($session['usuario']) ?>)</td>
                    <td data-label="Rol"><?= e($session['rol']) ?></td>
                    <td data-label="IP al ingresar"><?= $session['ip'] !== null ? e($session['ip']) : 'No disponible' ?></td>
                    <td data-label="Inicio"><?= e(formatSessionDate($session['iniciada_en'])) ?></td>
                    <td data-label="Última actividad"><?= e(formatSessionDate($session['ultima_actividad'])) ?></td>
                    <td data-label="Acción">
                        <?php if ((int) $session['id'] === $_SESSION['monitoreo_id']): ?>
                            Esta sesión
                        <?php else: ?>
                            <form method="post" class="inline" data-confirm="<?= e('¿Cerrar esta sesión de ' . $session['usuario'] . '?') ?>">
                                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                <input type="hidden" name="id" value="<?= (int) $session['id'] ?>">
                                <button type="submit" class="clients-button-archive">Cerrar sesión</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>
<?php portalEnd(); ?>
