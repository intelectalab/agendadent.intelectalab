<?php

namespace App\Domain\Estetica\Modelos;

use App\Domain\Catalogos\Modelos\Servicio;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class SesionEstetica extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'sesion_estetica';

    public const ZONAS = [
        'tercio_superior' => 'Tercio superior', 'glabela' => 'Glabela', 'patas_de_gallo' => 'Patas de gallo', 'surco_nasogeniano' => 'Surco nasogeniano',
        'labios' => 'Labios', 'menton' => 'Mentón', 'pomulos' => 'Pómulos', 'linea_mandibular' => 'Línea mandibular', 'atm' => 'ATM', 'otro' => 'Otra zona',
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function paciente()
    {
        return $this->belongsTo(Paciente::class);
    }

    public function servicio()
    {
        return $this->belongsTo(Servicio::class);
    }

    public function insumos()
    {
        return $this->hasMany(SesionEsteticaInsumo::class);
    }
}
