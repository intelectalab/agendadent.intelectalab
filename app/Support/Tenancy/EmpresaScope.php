<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Scope global obligatorio: filtra toda consulta por la empresa activa.
 *
 * Sin empresa activa:
 *  - en local y pruebas lanza excepción;
 *  - en producción no devuelve filas (falla cerrada, nunca abierta).
 */
class EmpresaScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $contexto = app(ContextoEmpresa::class);

        if (! $contexto->tieneEmpresa()) {
            if (app()->environment(['local', 'testing'])) {
                throw ConsultaSinEmpresaException::paraModelo($model::class);
            }

            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->where($model->qualifyColumn('empresa_id'), $contexto->empresaId());
    }
}
