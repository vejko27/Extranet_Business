<?php
declare(strict_types=1);

function sidebarLink(string $url, string $label, string $icon, bool $active = false): void
{
    $current = $active ? ' aria-current="page"' : '';
    echo '<a class="sidebar-link' . ($active ? ' is-active' : '') . '" href="' . e($url)
        . '" aria-label="' . e($label) . '" title="' . e($label) . '"' . $current . '>'
        . '<span class="sidebar-icon" aria-hidden="true">' . e($icon) . '</span>'
        . '<span class="sidebar-label">' . e($label) . '</span></a>';
}

function portalBrand(): void
{
    ?>
    <div class="portal-brand">
        <img src="../Logo/favicon-business.png" alt="">
        <span class="portal-brand-text">
            <strong>Smart Business Corporation</strong>
            <span>Freight Forwarder &amp; Logistics Operator</span>
        </span>
    </div>
    <?php
}

function portalStart(string $title): void
{
    global $db;
    $page = basename($_SERVER['SCRIPT_NAME']);
    $canViewUsers = puede('Usuarios y roles', 'ver');
    $canCreateUsers = $canViewUsers && puede('Usuarios y roles', 'crear');
    $canViewClients = puede('Clientes', 'ver');
    $canViewOperativos = puede('Operativos', 'ver');
    $canViewBasc = puede('BASC Comercial', 'ver');
    $canViewPersonal = puede('Recursos Humanos', 'ver');
    $canViewDocumentControl = $canViewPersonal || puede('Control de documentos', 'ver');
    $canViewPayslips = puede('Entrega de boletas', 'ver');
    $canViewCollections = puede('Cobranzas', 'ver');
    $canViewPdfReader = puede('Lector de PDFs sin Nombre', 'ver');
    $canViewCertifications = puede('Certificaciones y Auditorías', 'ver');
    $canViewGeneralManuals = puede('Manuales y procedimientos', 'ver');
    $canViewOperationManuals = puede('Manuales de Operaciones', 'ver');
    $canViewManuals = $canViewGeneralManuals || $canViewOperationManuals;
    $canManageManuals = $canViewGeneralManuals && (puede('Manuales y procedimientos', 'crear')
        || puede('Manuales y procedimientos', 'editar') || puede('Manuales y procedimientos', 'eliminar'));
    $canAccessAllManualAreas = $canViewGeneralManuals && puede('Manuales de todas las áreas', 'ver');
    $isAdmin = (int) $_SESSION['rol_id'] === 1;
    $sidebarManuals = [];
    if ($canViewManuals) {
        require __DIR__ . '/areas.php';
        require_once __DIR__ . '/manuales-acceso.php';
        try {
            $statement = $db->prepare('SELECT area FROM usuarios WHERE id = ?');
            $statement->execute([(int) $_SESSION['id_usuario']]);
            $userArea = $statement->fetchColumn();
            $sidebarAreas = areasManualesPermitidas(
                $areas, is_string($userArea) ? $userArea : '',
                $canViewGeneralManuals, $canAccessAllManualAreas, $canViewOperationManuals
            );
            if ($sidebarAreas) {
                $placeholders = implode(', ', array_fill(0, count($sidebarAreas), '?'));
                $statement = $db->prepare("SELECT id, titulo, area FROM manuales WHERE area IN ($placeholders) ORDER BY titulo, id");
                $statement->execute(array_keys($sidebarAreas));
                $sidebarManuals = $statement->fetchAll();
            }
        } catch (PDOException $exception) {
            error_log('Smart Business menú de manuales: ' . $exception->getMessage());
            http_response_code(503);
            exit('No fue posible cargar el menú de manuales. Contacta al administrador.');
        }
    }
    $openManualId = $page === 'manuales.php' && is_string($_GET['ver'] ?? null) && ctype_digit($_GET['ver'])
        ? (int) $_GET['ver'] : 0;
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> | Smart Business</title>
    <link rel="icon" type="image/png" sizes="64x64" href="../Logo/favicon-business.png">
    <link rel="stylesheet" href="../Estilos_CSS/portal.css?v=<?= filemtime(dirname(__DIR__) . '/Estilos_CSS/portal.css') ?>">
    <script src="../Desarrollos_JS/portal.js?v=<?= filemtime(dirname(__DIR__) . '/Desarrollos_JS/portal.js') ?>" defer></script>
</head>
<body>
<div class="portal-shell" id="portal-shell">
    <aside class="sidebar" aria-label="Menú lateral">
        <div class="sidebar-heading">
            <a class="sidebar-brand" href="dashboard.php" aria-label="Extranet Smart Business">
                <img class="brand-mark" src="../Logo/favicon-business.png" alt="">
                <span class="sidebar-label">Extranet <strong>Smart Business</strong></span>
            </a>
            <button type="button" class="sidebar-toggle" id="sidebar-toggle" aria-label="Reducir menú lateral" aria-pressed="false" title="Reducir menú lateral" hidden>
                <span aria-hidden="true">‹</span>
            </button>
            <button type="button" class="mobile-menu-toggle" id="mobile-menu-toggle" aria-controls="sidebar-nav sidebar-logout" aria-expanded="false" hidden>Menú</button>
        </div>
        <nav class="sidebar-nav" id="sidebar-nav" aria-label="Navegación principal">
            <?php sidebarLink('dashboard.php', 'Inicio', 'I', $page === 'dashboard.php'); ?>
            <?php if ($canViewPdfReader): ?>
                <?php sidebarLink('lector-pdf.php', 'Lector de PDFs sin Nombre', 'L', $page === 'lector-pdf.php'); ?>
            <?php endif; ?>
            <?php if ($canViewCertifications): ?>
                <?php sidebarLink('certificaciones-auditorias.php', 'Certificaciones y Auditorias', 'A', $page === 'certificaciones-auditorias.php'); ?>
            <?php endif; ?>
            <?php if ($canViewClients): ?>
                <details class="sidebar-group"<?= $page === 'clientes.php' ? ' open' : '' ?>>
                    <summary class="sidebar-link sidebar-group-heading" aria-label="Área Comercial">
                        <span class="sidebar-icon" aria-hidden="true">A</span>
                        <span class="sidebar-label">Área Comercial</span>
                        <span class="sidebar-group-chevron" aria-hidden="true">▾</span>
                    </summary>
                    <div class="sidebar-submenu">
                        <?php sidebarLink('clientes.php', 'Control de clientes homologados', 'C', $page === 'clientes.php'); ?>
                    </div>
                </details>
            <?php endif; ?>
            <?php if ($canViewOperativos): ?>
                <details class="sidebar-group"<?= $page === 'clientes.php' ? ' open' : '' ?>>
                    <summary class="sidebar-link sidebar-group-heading" aria-label="Operativos">
                        <span class="sidebar-icon" aria-hidden="true">O</span>
                        <span class="sidebar-label">Operativos</span>
                        <span class="sidebar-group-chevron" aria-hidden="true">▾</span>
                    </summary>
                    <div class="sidebar-submenu">
                        <?php sidebarLink('clientes.php', 'Control de clientes homologados', 'C', $page === 'clientes.php'); ?>
                    </div>
                </details>
            <?php endif; ?>
            <?php if ($canViewBasc): ?>
                <details class="sidebar-group"<?= $page === 'basc-comercial.php' ? ' open' : '' ?>>
                    <summary class="sidebar-link sidebar-group-heading" aria-label="BASC">
                        <span class="sidebar-icon" aria-hidden="true">B</span>
                        <span class="sidebar-label">BASC</span>
                        <span class="sidebar-group-chevron" aria-hidden="true">▾</span>
                    </summary>
                    <div class="sidebar-submenu">
                        <?php sidebarLink('basc-comercial.php', 'Comercial', 'C', $page === 'basc-comercial.php'); ?>
                    </div>
                </details>
            <?php endif; ?>
            <?php if ($canViewCollections): ?>
                <details class="sidebar-group"<?= in_array($page, ['cobranzas.php', 'cobranzas-analisis.php', 'cobros-recurrentes.php', 'cobranzas-revision.php', 'cobranzas-pagos.php', 'estado-cuenta.php'], true) ? ' open' : '' ?>>
                    <summary class="sidebar-link sidebar-group-heading" aria-label="Cobranza Básica">
                        <span class="sidebar-icon" aria-hidden="true">C</span>
                        <span class="sidebar-label">Cobranza Básica</span>
                        <span class="sidebar-group-chevron" aria-hidden="true">▾</span>
                    </summary>
                    <div class="sidebar-submenu">
                        <?php sidebarLink('cobranzas.php', 'Dashboard', 'D', $page === 'cobranzas.php'); ?>
                        <?php sidebarLink('cobranzas-analisis.php', 'Análisis de Cobranzas / Collection Analysis', 'A', $page === 'cobranzas-analisis.php'); ?>
                        <?php sidebarLink('cobros-recurrentes.php', 'Clientes por Cobrar', 'C', $page === 'cobros-recurrentes.php'); ?>
                        <?php sidebarLink('cobranzas-revision.php?historial=1', 'Historial de cargas', 'H', $page === 'cobranzas-revision.php'); ?>
                        <?php sidebarLink('cobranzas-pagos.php', 'Reporte de pagos', 'P', $page === 'cobranzas-pagos.php'); ?>
                    </div>
                </details>
            <?php endif; ?>
            <?php if ($canViewManuals): ?>
                <details class="sidebar-group"<?= $page === 'manuales.php' ? ' open' : '' ?>>
                    <summary class="sidebar-link sidebar-group-heading" aria-label="Procedimientos y Manuales">
                        <span class="sidebar-icon" aria-hidden="true">M</span>
                        <span class="sidebar-label">Procedimientos y Manuales</span>
                        <span class="sidebar-group-chevron" aria-hidden="true">▾</span>
                    </summary>
                    <div class="sidebar-submenu">
                        <?php foreach ($sidebarManuals as $sidebarManual): ?>
                            <?php
                            $sidebarLabel = count($sidebarAreas) > 1 && isset($areas[$sidebarManual['area']])
                                ? $sidebarManual['titulo'] . ' (' . $areas[$sidebarManual['area']] . ')'
                                : $sidebarManual['titulo'];
                            $sidebarUrl = 'manuales.php?area=' . rawurlencode($sidebarManual['area'])
                                . '&ver=' . (int) $sidebarManual['id'];
                            sidebarLink($sidebarUrl, $sidebarLabel, 'M', $openManualId === (int) $sidebarManual['id']);
                            ?>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php endif; ?>
            <?php if ($canManageManuals): ?>
                <?php sidebarLink('administrar-manuales.php', 'Administrar manuales', 'A', $page === 'administrar-manuales.php'); ?>
            <?php endif; ?>
            <?php if ($canViewDocumentControl || $canViewPayslips): ?>
                <details class="sidebar-group"<?= in_array($page, ['personal.php', 'personal-documentos.php', 'contratos.php', 'control-documentos.php', 'entrega-boletas.php'], true) ? ' open' : '' ?>>
                    <summary class="sidebar-link sidebar-group-heading" aria-label="Recursos Humanos">
                        <span class="sidebar-icon" aria-hidden="true">R</span>
                        <span class="sidebar-label">Recursos Humanos</span>
                        <span class="sidebar-group-chevron" aria-hidden="true">▾</span>
                    </summary>
                    <div class="sidebar-submenu">
                        <?php if ($canViewPersonal): ?>
                            <?php sidebarLink('personal.php', 'Personal', 'P', in_array($page, ['personal.php', 'personal-documentos.php'], true)); ?>
                            <?php sidebarLink('contratos.php', 'Contratos', 'C', $page === 'contratos.php'); ?>
                        <?php endif; ?>
                        <?php if ($canViewDocumentControl): ?>
                            <?php sidebarLink('control-documentos.php', 'Control de documentos', 'D', $page === 'control-documentos.php'); ?>
                        <?php endif; ?>
                        <?php if ($canViewPayslips): ?>
                            <?php sidebarLink('entrega-boletas.php', 'Entrega de Boletas', 'B', $page === 'entrega-boletas.php'); ?>
                        <?php endif; ?>
                    </div>
                </details>
            <?php endif; ?>
            <?php if ($canViewUsers): ?>
                <?php sidebarLink('usuarios.php', 'Usuarios y roles', 'U', $page === 'usuarios.php'); ?>
            <?php endif; ?>
            <?php if ($canCreateUsers): ?>
                <?php sidebarLink('usuarios.php#crear-usuario', 'Registrar usuario', '+'); ?>
            <?php endif; ?>
            <?php if ($isAdmin): ?>
                <?php sidebarLink('permisos.php', 'Roles y permisos', 'P', $page === 'permisos.php'); ?>
                <details class="sidebar-group"<?= $page === 'monitoreo-usuarios.php' ? ' open' : '' ?>>
                    <summary class="sidebar-link sidebar-group-heading" aria-label="Sistemas">
                        <span class="sidebar-icon" aria-hidden="true">S</span>
                        <span class="sidebar-label">Sistemas</span>
                        <span class="sidebar-group-chevron" aria-hidden="true">▾</span>
                    </summary>
                    <div class="sidebar-submenu">
                        <?php sidebarLink('monitoreo-usuarios.php', 'Monitoreo de Usuarios', 'M', $page === 'monitoreo-usuarios.php'); ?>
                    </div>
                </details>
            <?php endif; ?>
        </nav>
        <form class="sidebar-logout" id="sidebar-logout" action="logout.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <button type="submit" class="sidebar-link" aria-label="Cerrar sesión" title="Cerrar sesión">
                <span class="sidebar-icon" aria-hidden="true">↪</span>
                <span class="sidebar-label">Cerrar sesión</span>
            </button>
        </form>
    </aside>
    <div class="portal-content">
        <?php if ($page !== 'dashboard.php' && $page !== 'usuarios.php' && $page !== 'permisos.php' && $page !== 'clientes.php' && $page !== 'basc-comercial.php' && $page !== 'manuales.php' && $page !== 'administrar-manuales.php' && $page !== 'personal.php' && $page !== 'personal-documentos.php' && $page !== 'contratos.php' && $page !== 'control-documentos.php' && $page !== 'entrega-boletas.php' && $page !== 'cobranzas.php' && $page !== 'cobranzas-analisis.php' && $page !== 'cobros-recurrentes.php' && $page !== 'cobranzas-revision.php' && $page !== 'cobranzas-pagos.php' && $page !== 'estado-cuenta.php' && $page !== 'certificaciones-auditorias.php'): ?>
        <header class="portal-header">
            <?php portalBrand(); ?>
            <div class="portal-heading">
                <span class="eyebrow">Extranet Smart Business</span>
                <span class="portal-heading-title"><?= e($title) ?></span>
            </div>
        </header>
        <?php endif; ?>
        <main<?= in_array($page, ['estado-cuenta.php', 'cobranzas-pagos.php'], true) ? ' class="clients-main statement-main"' : ($page === 'dashboard.php' ? ' class="dashboard-main"' : ($page === 'usuarios.php' ? ' class="users-main"' : ($page === 'permisos.php' ? ' class="permissions-main"' : (in_array($page, ['clientes.php', 'basc-comercial.php', 'manuales.php', 'administrar-manuales.php', 'personal.php', 'personal-documentos.php', 'contratos.php', 'control-documentos.php', 'entrega-boletas.php', 'cobranzas.php', 'cobranzas-analisis.php', 'cobros-recurrentes.php', 'cobranzas-revision.php', 'certificaciones-auditorias.php'], true) ? ' class="clients-main"' : '')))) ?>>
    <?php
}

function portalEnd(): void
{
    echo '</main></div></div></body></html>';
}
