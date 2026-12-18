<?php
declare(strict_types=1);

function estadoVencimiento(string $end, DateTimeImmutable $today): array
{
    if ($end === '') {
        return ['pendiente', 'Fecha pendiente', null];
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $end);
    if (!$date || $date->format('Y-m-d') !== $end) {
        throw new RuntimeException('La fecha de vencimiento no es válida.');
    }
    $days = (int) $today->diff($date)->format('%r%a');
    if ($days <= 0) {
        return ['vencido', 'Vencido', $days];
    }
    if ($days <= 6) {
        return ['por-vencer', 'Por vencer', $days];
    }
    return ['vigente', 'Vigente', $days];
}

function estadoVencimientoContrato(string $type, string $end, DateTimeImmutable $today): array
{
    if ($type === '01 - a Plazo Indeterminado' && $end === '') {
        return ['no-vence', 'No vence', null];
    }
    return estadoVencimiento($end, $today);
}
