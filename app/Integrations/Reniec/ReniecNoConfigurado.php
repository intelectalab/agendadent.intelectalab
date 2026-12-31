<?php

namespace App\Integrations\Reniec;

/**
 * Mientras no se contrate el servicio de RENIEC (DECISIÓN ABIERTA), se comporta como
 * "RENIEC no respondió": la admisión sigue y el paciente queda pendiente de validar.
 * Nunca inventa nombres.
 */
class ReniecNoConfigurado implements ConsultaReniec
{
    public function consultarDni(string $dni): ?array
    {
        return null;
    }
}
