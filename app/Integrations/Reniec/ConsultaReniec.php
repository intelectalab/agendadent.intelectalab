<?php

namespace App\Integrations\Reniec;

/**
 * CLAUDE.md 2.9: RENIEC es dependencia blanda. Si no responde, la admisión sigue
 * y la validación se reintenta (docs/api.md §3).
 */
interface ConsultaReniec
{
    /** @return array{nombres:string,apellido_paterno:string,apellido_materno:?string}|null null si no responde */
    public function consultarDni(string $dni): ?array;
}
