<?php

namespace App\Domain\Empresa\Modelos;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** La empresa es la raíz del aislamiento: no lleva empresa_id ni scope. */
class Empresa extends Model
{
    use HasUuids;

    protected $table = 'empresa';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    protected $guarded = ['id'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }
}
