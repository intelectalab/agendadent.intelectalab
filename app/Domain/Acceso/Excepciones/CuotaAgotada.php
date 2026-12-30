<?php

namespace App\Domain\Acceso\Excepciones;

use Illuminate\Validation\ValidationException;

/**
 * Cuota mensual agotada. El aviso al administrador se registra al renderizar la
 * respuesta, cuando ya se deshizo la transacción del acto que se intentó iniciar.
 */
class CuotaAgotada extends ValidationException
{
    public int $usuarioId;

    public int $empresaId;

    public string $periodo;

    public static function para(int $usuarioId, int $empresaId, string $periodo, string $mensaje): self
    {
        $e = static::withMessages(['cuota' => $mensaje]);
        $e->usuarioId = $usuarioId;
        $e->empresaId = $empresaId;
        $e->periodo = $periodo;

        return $e;
    }
}
