<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';

$canViewUsers = puede('Usuarios y roles', 'ver');
$canCreateUsers = $canViewUsers && puede('Usuarios y roles', 'crear');
$canViewClients = puede('Clientes', 'ver') || puede('Operativos', 'ver');
$canViewBasc = puede('BASC Comercial', 'ver');
$canViewManuals = puede('Manuales y procedimientos', 'ver') || puede('Manuales de Operaciones', 'ver');
$canViewPersonal = puede('Recursos Humanos', 'ver');
$canViewDocumentControl = $canViewPersonal || puede('Control de documentos', 'ver');
$canViewPayslips = puede('Entrega de boletas', 'ver');
$canViewCollections = puede('Cobranzas', 'ver');
$canViewPdfReader = puede('Lector de PDFs sin Nombre', 'ver');
$canViewCertifications = puede('Certificaciones y Auditorías', 'ver');
$isAdmin = (int) $_SESSION['rol_id'] === 1;

portalStart('Inicio');
?>
<div class="dashboard-intro">
    <?php portalBrand(); ?>
    <div>
        <h1>Bienvenido, <?= e($currentUser['nombre']) ?></h1>
        <p>Selecciona una opción para comenzar.</p>
    </div>
</div>

<?php if ($canViewUsers || $canViewClients || $canViewBasc || $canViewManuals || $canViewDocumentControl || $canViewPayslips || $canViewCollections || $canViewPdfReader || $canViewCertifications || $isAdmin): ?>
<section class="dashboard-section" aria-label="Accesos rápidos">
    <div class="dashboard-grid">
        <?php if ($canViewClients): ?>
            <a class="dashboard-card" href="clientes.php">
                <strong>Clientes</strong>
                <span>Consulta el listado de clientes del área comercial.</span>
            </a>
        <?php endif; ?>
        <?php if ($canViewBasc): ?>
            <a class="dashboard-card" href="basc-comercial.php">
                <strong>BASC - Comercial</strong>
                <span>Consulta los clientes homologados.</span>
            </a>
        <?php endif; ?>
        <?php if ($canViewCollections): ?>
            <a class="dashboard-card" href="cobranzas.php">
                <strong>Cobranzas</strong>
                <span>Consulta el tablero de cobranzas.</span>
            </a>
        <?php endif; ?>
        <?php if ($canViewManuals): ?>
            <a class="dashboard-card" href="manuales.php">
                <strong>Procedimientos y Manuales</strong>
                <span>Consulta los documentos disponibles por área.</span>
            </a>
        <?php endif; ?>
        <?php if ($canViewPersonal): ?>
            <a class="dashboard-card" href="personal.php">
                <strong>Recursos Humanos</strong>
                <span>Consulta las fichas del personal.</span>
            </a>
        <?php endif; ?>
        <?php if ($canViewDocumentControl): ?>
            <a class="dashboard-card" href="control-documentos.php">
                <strong>Control de documentos</strong>
                <span>Consulta los documentos y sus vencimientos.</span>
            </a>
        <?php endif; ?>
        <?php if ($canViewPayslips): ?>
            <a class="dashboard-card" href="entrega-boletas.php">
                <strong>Entrega de Boletas</strong>
                <span>Consulta el control anual de entregas al personal.</span>
            </a>
        <?php endif; ?>
        <?php if ($canViewUsers): ?>
            <a class="dashboard-card" href="usuarios.php">
                <strong>Usuarios y roles</strong>
                <span>Consulta los usuarios y administra sus accesos.</span>
            </a>
        <?php endif; ?>
        <?php if ($canCreateUsers): ?>
            <a class="dashboard-card" href="usuarios.php#crear-usuario">
                <strong>Registrar usuario</strong>
                <span>Crea una cuenta y asígnale un rol.</span>
            </a>
        <?php endif; ?>
        <?php if ($canViewPdfReader): ?>
            <a class="dashboard-card" href="lector-pdf.php">
                <strong>Lector de PDFs sin Nombre</strong>
                <span>Detecta nombres para tus documentos y revísalos antes de descargarlos.</span>
            </a>
        <?php endif; ?>
        <?php if ($canViewCertifications): ?>
            <a class="dashboard-card" href="certificaciones-auditorias.php">
                <strong>Certificaciones y Auditorías / Certifications and Audits</strong>
                <span>Consulta, visualiza y descarga los documentos autorizados. / View and download authorized documents.</span>
            </a>
        <?php endif; ?>
        <?php if ($isAdmin): ?>
            <a class="dashboard-card" href="permisos.php">
                <strong>Roles y permisos</strong>
                <span>Define los permisos de cada rol por módulo.</span>
            </a>
        <?php endif; ?>
    </div>
</section>
<?php else: ?>
<div class="card"><p>Has iniciado sesión correctamente. Aún no tienes módulos asignados.</p></div>
<?php endif; ?>
<?php portalEnd(); ?>
