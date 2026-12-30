<?php

namespace App\Domain\Laboratorio\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Laboratorio extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'laboratorio';

    protected $casts = ['activo' => 'boolean'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function ordenes()
    {
        return $this->hasMany(OrdenLaboratorio::class);
    }
}
