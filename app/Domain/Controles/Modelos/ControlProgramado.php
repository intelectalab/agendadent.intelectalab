<?php

namespace App\Domain\Controles\Modelos;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Catalogos\Modelos\Servicio;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class ControlProgramado extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'control_programado';

    protected $casts = ['vence_el' => 'date', 'avisado_en' => 'datetime'];

    public const ESTADOS = ['programado' => 'Por avisar', 'avisado' => 'Avisado', 'agendado' => 'Agendado', 'descartado' => 'Descartado'];

    public const ABIERTOS = ['programado', 'avisado'];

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

    public function profesional()
    {
        return $this->belongsTo(Profesional::class);
    }

    public function atencionOrigen()
    {
        return $this->belongsTo(Atencion::class, 'atencion_origen_id');
    }

    public function cita()
    {
        return $this->belongsTo(Cita::class);
    }

    public function descartadoPor()
    {
        return $this->belongsTo(Usuario::class, 'descartado_por_id');
    }

    public function estaAbierto(): bool
    {
        return in_array($this->estado, self::ABIERTOS, true);
    }
}
