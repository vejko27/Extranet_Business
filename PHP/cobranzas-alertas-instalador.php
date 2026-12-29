<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';

if ((int) $_SESSION['rol_id'] !== 1) {
    http_response_code(403);
    exit('Acceso denegado.');
}

$scriptPath = __DIR__ . '\PHP_MAILER_COBRANZAS\enviar-alertas-semanales.php';
$scriptPath = str_replace('/', '\\', $scriptPath);
$installer = <<<'POWERSHELL'
param(
    [string]$PhpPath = 'C:\xampp\php\php.exe',
    [string]$TaskName = 'SmartBusiness-Cobranzas-Alertas-Semanales'
)

$ErrorActionPreference = 'Stop'
$isAdmin = (New-Object Security.Principal.WindowsPrincipal(
    [Security.Principal.WindowsIdentity]::GetCurrent()
)).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
if (-not $isAdmin) {
    throw 'Ejecuta este instalador con "Ejecutar como administrador".'
}
if (-not (Test-Path -LiteralPath $PhpPath)) {
    throw "No se encontró PHP en $PhpPath."
}
POWERSHELL;
$installer .= "\n\$ScriptPath = " . var_export($scriptPath, true) . "\n";
$installer .= <<<'POWERSHELL'
if (-not (Test-Path -LiteralPath $ScriptPath)) {
    throw "No se encontró el script de alertas en $ScriptPath."
}
$LogDirectory = 'C:\xampp\logs'
New-Item -ItemType Directory -Path $LogDirectory -Force | Out-Null
$LogPath = Join-Path $LogDirectory 'smart-business-cobranzas-alertas.log'
$Command = """$PhpPath"" ""$ScriptPath"" >> ""$LogPath"" 2>&1"
$Action = New-ScheduledTaskAction -Execute $env:ComSpec -Argument ("/d /c ""$Command""")
$Trigger = New-ScheduledTaskTrigger -Weekly -DaysOfWeek Monday -At 08:00
$Settings = New-ScheduledTaskSettingsSet `
    -StartWhenAvailable `
    -RestartCount 3 `
    -RestartInterval (New-TimeSpan -Minutes 15) `
    -ExecutionTimeLimit (New-TimeSpan -Minutes 30) `
    -AllowStartIfOnBatteries `
    -DontStopIfGoingOnBatteries
$Principal = New-ScheduledTaskPrincipal -UserId $env:USERNAME -LogonType S4U -RunLevel Limited
Unregister-ScheduledTask -TaskName $TaskName -Confirm:$false -ErrorAction SilentlyContinue
Register-ScheduledTask -TaskName $TaskName -Action $Action -Trigger $Trigger `
    -Settings $Settings -Principal $Principal `
    -Description 'Alertas semanales de Cobranzas, lunes 08:00 hora de Lima.' | Out-Null
Write-Host "Tarea instalada: $TaskName"
Write-Host 'Próxima ejecución: lunes a las 08:00.'
POWERSHELL;

header('Content-Type: text/plain; charset=UTF-8');
header('Content-Disposition: attachment; filename="instalar-alertas-cobranzas.ps1"');
header('Content-Length: ' . strlen($installer));
header('Cache-Control: private, no-store');
echo $installer;
