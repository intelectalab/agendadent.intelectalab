<?php

namespace App\Domain\HistoriaClinica\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Profesional extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'profesional';

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function nombreCompleto(): string
    {
        return "{$this->nombres} {$this->apellidos}";
    }
}
