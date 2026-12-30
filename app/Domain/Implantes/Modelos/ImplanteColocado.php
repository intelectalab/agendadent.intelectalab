<?php

namespace App\Domain\Implantes\Modelos;

use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class ImplanteColocado extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'implante_colocado';

    protected $casts = ['colocado_el' => 'date', 'cargado_el' => 'date', 'falla_el' => 'date', 'injerto_oseo' => 'boolean', 'membrana' => 'boolean'];

    public const ESTADOS = ['osteointegrando' => 'Osteointegrando', 'cargado' => 'Cargado', 'fallido' => 'Fallido', 'explantado' => 'Explantado'];

    public const CARGAS = ['inmediata' => 'Inmediata', 'diferida' => 'Diferida', 'sin_definir' => 'Sin definir'];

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

    public function atencion()
    {
        return $this->belongsTo(Atencion::class);
    }

    public function profesional()
    {
        return $this->belongsTo(Profesional::class);
    }

    public function controles()
    {
        return $this->hasMany(ImplanteControl::class, 'implante_id')->orderBy('fecha');
    }
}
