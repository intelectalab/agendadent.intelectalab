<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Model;

/**
 * Modelo base de toda tabla de negocio. Tablas en singular y en español,
 * marcas de tiempo creado_en / actualizado_en (docs/modelo-datos.md).
 */
abstract class ModeloDeEmpresa extends Model
{
    use PerteneceAEmpresa;

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    protected $guarded = ['id', 'empresa_id'];
}
