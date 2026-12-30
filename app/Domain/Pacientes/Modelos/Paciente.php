<?php

namespace App\Domain\Pacientes\Modelos;

use App\Domain\HistoriaClinica\Modelos\HistoriaClinica;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Paciente extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'paciente';

    protected $casts = [
        'fecha_nacimiento' => 'date',
        'validado_reniec_en' => 'datetime',
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function convenio()
    {
        return $this->belongsTo(\App\Domain\Convenios\Modelos\Convenio::class);
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function historiaClinica(): HasOne
    {
        return $this->hasOne(HistoriaClinica::class);
    }

    public function nombreCompleto(): string
    {
        $apellidos = trim("{$this->apellido_paterno} {$this->apellido_materno}");

        return "{$apellidos}, {$this->nombres}";
    }

    public function edad(): int
    {
        return $this->fecha_nacimiento->age;
    }
}
