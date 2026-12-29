<?php

namespace App\Support\Tenancy;

use RuntimeException;

/**
 * Se lanza cuando una consulta sobre una tabla de negocio llega sin empresa activa.
 * En local y pruebas esto es un error, no una lista vacía (invariante 2.1).
 */
class ConsultaSinEmpresaException extends RuntimeException
{
    public static function paraModelo(string $modelo): self
    {
        return new self("Consulta sobre {$modelo} sin empresa activa. Toda consulta de negocio exige empresa (CLAUDE.md 2.1).");
    }
}
