<?php

namespace App\Support\Tenancy;

/**
 * Trait del modelo base de toda tabla de negocio.
 *
 * - Aplica EmpresaScope a toda consulta.
 * - Al crear, fija empresa_id desde el contexto y descarta cualquier valor que
 *   venga de afuera: un empresa_id del cliente nunca se respeta.
 */
trait PerteneceAEmpresa
{
    public static function bootPerteneceAEmpresa(): void
    {
        static::addGlobalScope(new EmpresaScope);

        static::creating(function ($modelo) {
            $contexto = app(ContextoEmpresa::class);

            if (! $contexto->tieneEmpresa()) {
                throw ConsultaSinEmpresaException::paraModelo($modelo::class);
            }

            $modelo->empresa_id = $contexto->empresaId();
        });

        static::updating(function ($modelo) {
            if ($modelo->isDirty('empresa_id')) {
                throw new \LogicException('empresa_id no se modifica nunca.');
            }
        });
    }
}
