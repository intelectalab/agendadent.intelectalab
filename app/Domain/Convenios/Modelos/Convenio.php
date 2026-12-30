<?php

namespace App\Domain\Convenios\Modelos;

use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Convenio extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'convenio';

    protected $casts = ['vigente_hasta' => 'date', 'activo' => 'boolean'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function lista()
    {
        return $this->belongsTo(ListaPrecio::class, 'lista_precio_id');
    }

    public function pacientes()
    {
        return $this->hasMany(Paciente::class);
    }

    public function vigenteEl(string $fecha): bool
    {
        return $this->activo && (! $this->vigente_hasta || $this->vigente_hasta->toDateString() >= $fecha);
    }
}
