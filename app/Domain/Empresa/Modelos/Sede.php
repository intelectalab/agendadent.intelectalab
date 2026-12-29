<?php

namespace App\Domain\Empresa\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Sede extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'sede';

    public function uniqueIds(): array
    {
        return ['uuid'];
    }
}
