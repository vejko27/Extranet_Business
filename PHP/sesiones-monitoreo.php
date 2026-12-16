<?php
declare(strict_types=1);

function formatSessionDate(string $utc): string
{
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('America/Lima'))
        ->format('d/m/Y H:i:s');
}

function limpiarSesionesExpiradas(PDO $db): void
{
    $db->exec('DELETE FROM sesiones_usuarios WHERE ultima_actividad < UTC_TIMESTAMP(6) - INTERVAL 2 HOUR');
}

function registrarSesionMonitoreada(PDO $db, int $userId, int $version, ?string $remoteAddress): array
{
    $token = bin2hex(random_bytes(32));
    $ip = $remoteAddress !== null && filter_var($remoteAddress, FILTER_VALIDATE_IP) ? $remoteAddress : null;
    $statement = $db->prepare(
        'INSERT INTO sesiones_usuarios (usuario_id, version_sesion, token_hash, ip, iniciada_en, ultima_actividad)
         VALUES (?, ?, ?, ?, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6))'
    );
    $statement->execute([$userId, $version, hash('sha256', $token), $ip]);

    return ['id' => (int) $db->lastInsertId(), 'token' => $token];
}

function registrarIngreso(PDO $db, int $userId): void
{
    $statement = $db->prepare('INSERT INTO historial_ingresos (usuario_id, ingresado_en) VALUES (?, UTC_TIMESTAMP(6))');
    $statement->execute([$userId]);
}

function listarHistorialIngresos(PDO $db, int $userId, int $offset): array
{
    $sql = 'SELECT h.ingresado_en, u.nombre, u.usuario
            FROM historial_ingresos h JOIN usuarios u ON u.id = h.usuario_id';
    if ($userId > 0) {
        $sql .= ' WHERE h.usuario_id = :usuario';
    }
    $sql .= ' ORDER BY h.ingresado_en DESC, h.id DESC LIMIT 51 OFFSET :offset';
    $statement = $db->prepare($sql);
    if ($userId > 0) {
        $statement->bindValue(':usuario', $userId, PDO::PARAM_INT);
    }
    $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
    $statement->execute();
    return $statement->fetchAll();
}

function actualizarSesionMonitoreada(PDO $db, int $id, int $userId, int $version, string $token): bool
{
    $statement = $db->prepare(
        'UPDATE sesiones_usuarios
         SET ultima_actividad = GREATEST(UTC_TIMESTAMP(6), ultima_actividad + INTERVAL 1 MICROSECOND)
         WHERE id = ? AND usuario_id = ? AND version_sesion = ? AND token_hash = ?
           AND ultima_actividad >= UTC_TIMESTAMP(6) - INTERVAL 2 HOUR'
    );
    $statement->execute([$id, $userId, $version, hash('sha256', $token)]);
    return $statement->rowCount() === 1;
}

function cerrarSesionMonitoreada(PDO $db, int $id, int $userId, string $token): void
{
    $statement = $db->prepare('DELETE FROM sesiones_usuarios WHERE id = ? AND usuario_id = ? AND token_hash = ?');
    $statement->execute([$id, $userId, hash('sha256', $token)]);
}

function revocarSesionMonitoreada(PDO $db, int $id, int $currentId): bool
{
    $statement = $db->prepare('DELETE FROM sesiones_usuarios WHERE id = ? AND id <> ?');
    $statement->execute([$id, $currentId]);
    return $statement->rowCount() === 1;
}

function listarSesionesMonitoreadas(PDO $db): array
{
    return $db->query(
        "SELECT s.id, s.ip, s.iniciada_en, s.ultima_actividad, u.nombre, u.usuario, r.nombre AS rol
         FROM sesiones_usuarios s JOIN usuarios u ON u.id = s.usuario_id
         JOIN roles r ON r.id = u.rol_id
         WHERE s.ultima_actividad >= UTC_TIMESTAMP(6) - INTERVAL 2 HOUR
           AND u.estado = 'activo' AND s.version_sesion = u.version_sesion
         ORDER BY s.ultima_actividad DESC, s.id DESC"
    )->fetchAll();
}
