<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/cobranzas-datos.php';
exigirPermiso('Cobranzas', 'ver');

$loadValue = $_GET['carga'] ?? null;
$clientCode = $_GET['cliente'] ?? null;
if (!is_string($loadValue) || !ctype_digit($loadValue) || (int) $loadValue < 1
    || !is_string($clientCode) || $clientCode === '' || mb_strlen($clientCode) > 100
) {
    http_response_code(400);
    exit('Selecciona una carga y un cliente válidos.');
}

try {
    $load = cargaCobranzas(cargasCobranzas($db), $loadValue);
    if ($load === null) {
        http_response_code(404);
        exit('La carga seleccionada no existe.');
    }

    $statement = $db->prepare('SELECT MIN(cliente_nombre) AS cliente_nombre, COUNT(*) AS documentos
        FROM cobranzas_documentos WHERE importacion_id = ? AND cliente_codigo = ?');
    $statement->execute([(int) $load['id'], $clientCode]);
    $client = $statement->fetch();
    if (!$client || (int) $client['documentos'] === 0) {
        http_response_code(404);
        exit('El cliente no aparece en la carga seleccionada.');
    }
} catch (InvalidArgumentException $exception) {
    http_response_code(400);
    exit(e($exception->getMessage()));
} catch (PDOException $exception) {
    error_log('Smart Business preparación de correo de cobranzas: ' . $exception->getMessage());
    http_response_code(503);
    exit('No se pudo preparar el correo. Contacta al administrador.');
}

$defaultMessage = "Hola,\n\nTe compartimos el estado de cuenta de {$client['cliente_nombre']} correspondiente al período {$load['desde']} al {$load['hasta']}.\n\nQuedamos atentos a tus comentarios.\n\nSaludos,\nÁrea de Cobranzas";
$statementUrl = 'estado-cuenta.php?' . http_build_query(['carga' => $load['id'], 'cliente' => $clientCode]);

portalStart('Enviar estado de cuenta por correo');
?>
<div class="clients-header">
    <?php portalBrand(); ?>
    <div><h1>Enviar estado de cuenta</h1><p><?= e($client['cliente_nombre']) ?> · Código <?= e($clientCode) ?></p></div>
</div>
<section class="card statement-email-page" data-email-composer aria-label="Redactar correo">
    <div class="statement-email-fields">
        <label for="statement-email-to">Para
            <input id="statement-email-to" name="destinatario" type="email" multiple required autocomplete="email" placeholder="cliente@empresa.com">
            <small>Separa varias direcciones con comas.</small>
        </label>
        <label for="statement-email-cc">CC (copia)
            <input id="statement-email-cc" name="copias" type="email" multiple autocomplete="email" placeholder="copia@empresa.com">
            <small>Opcional. Separa varias direcciones con comas.</small>
        </label>
        <label class="statement-email-wide" for="statement-email-subject">Asunto
            <input id="statement-email-subject" name="asunto" type="text" maxlength="200" required value="<?= e('Estado de cuenta - ' . $client['cliente_nombre']) ?>">
        </label>
        <label class="statement-email-wide" for="statement-email-message">Mensaje
            <textarea id="statement-email-message" name="mensaje" rows="9" required><?= e($defaultMessage) ?></textarea>
        </label>
    </div>

    <p class="statement-email-note">Se abrirá la aplicación de correo predeterminada con los datos anteriores. El estado de cuenta no se adjunta automáticamente: <a href="<?= e($statementUrl) ?>" target="_blank" rel="noopener">ábrelo aquí</a>, guárdalo como PDF y adjúntalo manualmente antes de enviar el correo.</p>

    <div class="statement-email-actions">
        <a class="button button-secondary" href="<?= e($statementUrl) ?>">Volver al estado de cuenta</a>
        <button type="button" class="statement-email-open" data-open-email hidden>Abrir mi correo</button>
    </div>
    <p class="statement-email-feedback" data-email-feedback role="status" aria-live="polite"></p>
</section>
<?php portalEnd(); ?>
