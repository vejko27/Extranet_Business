<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../database.php';
require __DIR__ . '/../sesiones-monitoreo.php';

$db = database();
$db->exec('CREATE TEMPORARY TABLE roles (id INT UNSIGNED PRIMARY KEY, nombre VARCHAR(100) NOT NULL)');
$db->exec("CREATE TEMPORARY TABLE usuarios (
    id INT UNSIGNED PRIMARY KEY, nombre VARCHAR(100) NOT NULL, usuario VARCHAR(100) NOT NULL,
    rol_id INT UNSIGNED NOT NULL, estado VARCHAR(10) NOT NULL, version_sesion INT UNSIGNED NOT NULL
)");
$db->exec("INSERT INTO roles VALUES (1, 'Administrador'), (2, 'Usuario')");
$db->exec("INSERT INTO usuarios VALUES (1, 'Usuario activo', 'activo', 1, 'activo', 1), (2, 'Usuario inactivo', 'inactivo', 2, 'inactivo', 1)");
$db->exec(
    "CREATE TEMPORARY TABLE sesiones_usuarios (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        usuario_id INT UNSIGNED NOT NULL,
        version_sesion INT UNSIGNED NOT NULL,
        token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        ip VARCHAR(45) CHARACTER SET ascii DEFAULT NULL,
        iniciada_en DATETIME(6) NOT NULL,
        ultima_actividad DATETIME(6) NOT NULL,
        UNIQUE KEY (token_hash)
    ) ENGINE=InnoDB"
);
$db->exec(
    "CREATE TEMPORARY TABLE historial_ingresos (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        usuario_id INT UNSIGNED NOT NULL,
        ingresado_en DATETIME(6) NOT NULL
    ) ENGINE=InnoDB"
);

function assertSession(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

assertSession(formatSessionDate('2026-12-11 16:04:24.000000') === '11/12/2026 11:04:24', 'La hora no corresponde a Perú.');
assertSession(formatSessionDate('2026-01-01 02:30:00.000000') === '31/12/2025 21:30:00', 'No se convirtió correctamente el cambio de día.');

$first = registrarSesionMonitoreada($db, 1, 1, '192.0.2.1');
$second = registrarSesionMonitoreada($db, 1, 1, '2001:db8::1');
$inactive = registrarSesionMonitoreada($db, 2, 1, '192.0.2.2');
$oldVersion = registrarSesionMonitoreada($db, 1, 0, '192.0.2.3');
assertSession(count(listarSesionesMonitoreadas($db)) === 2, 'Se mostraron sesiones de usuarios inactivos o versiones anteriores.');
assertSession(!revocarSesionMonitoreada($db, $first['id'], $first['id']), 'Se permitió cerrar la sesión actual.');
$row = $db->query('SELECT token_hash, ip FROM sesiones_usuarios WHERE id = ' . $first['id'])->fetch();
assertSession($row['token_hash'] === hash('sha256', $first['token']), 'El token no se guardó como hash.');
assertSession($row['ip'] === '192.0.2.1', 'No se registró la IP válida.');
assertSession(actualizarSesionMonitoreada($db, $first['id'], 1, 1, $first['token']), 'No se actualizó la sesión.');
assertSession(actualizarSesionMonitoreada($db, $first['id'], 1, 1, $first['token']), 'No se pudo actualizar de nuevo inmediatamente.');
assertSession(!actualizarSesionMonitoreada($db, $first['id'], 1, 1, $second['token']), 'Se aceptó un token incorrecto.');
assertSession(!actualizarSesionMonitoreada($db, $first['id'], 2, 1, $first['token']), 'Se aceptó otro usuario.');
assertSession(!actualizarSesionMonitoreada($db, $first['id'], 1, 2, $first['token']), 'Se aceptó otra versión de sesión.');

cerrarSesionMonitoreada($db, $first['id'], 1, $second['token']);
assertSession(actualizarSesionMonitoreada($db, $first['id'], 1, 1, $first['token']), 'Un token incorrecto cerró la sesión.');
assertSession(revocarSesionMonitoreada($db, $first['id'], $second['id']), 'No se pudo revocar la sesión seleccionada.');
assertSession(!actualizarSesionMonitoreada($db, $first['id'], 1, 1, $first['token']), 'La sesión cerrada siguió activa.');
assertSession(actualizarSesionMonitoreada($db, $second['id'], 1, 1, $second['token']), 'Se cerró otra sesión del mismo usuario.');
cerrarSesionMonitoreada($db, $inactive['id'], 2, $inactive['token']);
cerrarSesionMonitoreada($db, $oldVersion['id'], 1, $oldVersion['token']);

$expired = registrarSesionMonitoreada($db, 2, 1, 'no es una IP');
$statement = $db->prepare('UPDATE sesiones_usuarios SET ultima_actividad = UTC_TIMESTAMP(6) - INTERVAL 3 HOUR WHERE id = ?');
$statement->execute([$expired['id']]);
assertSession(!actualizarSesionMonitoreada($db, $expired['id'], 2, 1, $expired['token']), 'Una sesión expirada se reactivó.');
assertSession(count(listarSesionesMonitoreadas($db)) === 1, 'Se mostró una sesión expirada.');
$statement = $db->prepare('SELECT ip FROM sesiones_usuarios WHERE id = ?');
$statement->execute([$expired['id']]);
assertSession($statement->fetch()['ip'] === null, 'Se aceptó una IP inválida.');
limpiarSesionesExpiradas($db);
assertSession((int) $db->query('SELECT COUNT(*) FROM sesiones_usuarios')->fetchColumn() === 1, 'La limpieza no respetó las sesiones activas.');

$db->beginTransaction();
registrarIngreso($db, 1);
$db->rollBack();
assertSession(count(listarHistorialIngresos($db, 0, 0)) === 0, 'Un ingreso revertido quedó en el historial.');
$db->beginTransaction();
registrarIngreso($db, 1);
registrarIngreso($db, 2);
$db->commit();
assertSession(count(listarHistorialIngresos($db, 1, 0)) === 1, 'El filtro no separó los ingresos por usuario.');
assertSession(count(listarHistorialIngresos($db, 2, 0)) === 1, 'No se conservó el ingreso de un usuario inactivo.');
cerrarSesionMonitoreada($db, $second['id'], 1, $second['token']);
assertSession(count(listarHistorialIngresos($db, 1, 0)) === 1, 'El historial se perdió al cerrar la sesión.');
for ($i = 0; $i < 51; $i++) {
    registrarIngreso($db, 1);
}
assertSession(count(listarHistorialIngresos($db, 1, 0)) === 51, 'La primera página no incluye el indicador de página siguiente.');
assertSession(count(listarHistorialIngresos($db, 1, 50)) === 2, 'La segunda página no contiene los ingresos restantes.');

echo "Pruebas de monitoreo de sesiones correctas.\n";
