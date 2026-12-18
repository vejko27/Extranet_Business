<?php
declare(strict_types=1);

function areasManualesPermitidas(array $areas, string $userArea, bool $general, bool $allAreas, bool $operations): array
{
    $available = $general && $allAreas ? $areas : [];
    if ($general && isset($areas[$userArea])) {
        $available[$userArea] = $areas[$userArea];
    }
    if ($operations && isset($areas['operaciones'])) {
        $available['operaciones'] = $areas['operaciones'];
    }
    return $available;
}
