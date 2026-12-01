<?php
declare(strict_types=1);

function criticidadBasc(array $client): array
{
    $score = 0;
    $missing = false;
    foreach (['cadena_suministro', 'contacto_mercaderia', 'menos_dos_anos', 'sin_certificacion', 'sin_historial'] as $key) {
        $score += ($client[$key] ?? '') === 'si' ? 1 : 0;
        $missing = $missing || ($client[$key] ?? '') === '';
    }

    return [
        'score' => $score,
        'missing' => $missing,
        'key' => $score === 0 ? 'sin_clasificar' : ($score <= 2 ? 'no_critico' : 'critico'),
        'label' => $score === 0 ? 'Sin clasificar' : ($score <= 2 ? 'NO CRÍTICO' : 'CRÍTICO'),
        'class' => $score === 0 ? 'basc-unrated' : ($score <= 2 ? 'basc-not-critical' : 'basc-critical'),
    ];
}
