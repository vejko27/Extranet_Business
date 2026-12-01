<?php
declare(strict_types=1);

require_once __DIR__ . '/vencimientos.php';

$documentChecklist = [
    'confidencialidad' => ['Acuerdo de confidencialidad', 'No vence', true],
    'antecedentes' => ['Antecedentes', 'Cada 3 meses', false],
    'estudios' => ['Certificado de estudios', 'No vence', true],
    'cv' => ['CV', 'No vence', true],
    'dni' => ['DNI', 'Vencimiento manual', false],
    'seguridad' => ['Estudio de seguridad para empleados', 'No vence', true],
    'examenes' => ['Exámenes', 'Cada 2 años', false],
    'visita' => ['Visita domiciliaria', 'Cada 2 años', false],
    'resumen' => ['Ficha de resumen', 'Vencimiento manual', false],
    'quinta' => ['Certificado de 5ta categoría', 'Vencimiento manual', false],
    'mof' => ['MOF', 'Vencimiento manual', false],
    'otros' => ['Otros', 'Vencimiento manual', false],
];

function estadoDocumentoChecklist(bool $received, bool $neverExpires, string $expiry, DateTimeImmutable $today): array
{
    if (!$received) {
        return ['no-recibido', 'No marcado', null];
    }
    if ($neverExpires) {
        return ['no-vence', 'No vence', null];
    }
    return estadoVencimiento($expiry, $today);
}
