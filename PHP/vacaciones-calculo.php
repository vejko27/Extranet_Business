<?php
declare(strict_types=1);

function diasVacacionesGanados(string $ingreso, ?string $cese, string $corte): int
{
    $hasta = $cese ? min($corte, $cese) : $corte;
    if ($ingreso > $hasta) {
        return 0;
    }
    return (new DateTimeImmutable($ingreso))->diff(new DateTimeImmutable($hasta))->y * 30;
}
