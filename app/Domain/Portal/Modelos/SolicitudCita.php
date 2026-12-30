<?php

namespace App\Domain\Portal\Modelos;

use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Empresa\Modelos\Sede;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

/** Pedido de cita del paciente. No ocupa sillón hasta que recepción lo confirma. */
class SolicitudCita extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'solicitud_cita';

    protected $casts = ['fecha_preferida' => 'date', 'solicitada_en' => 'datetime'];

    public const FRANJAS = ['manana' => 'Mañana (8 a 12)', 'tarde' => 'Tarde (12 a 6)', 'noche' => 'Noche (6 en adelante)'];

    public const ESTADOS = ['pendiente' => 'Pendiente', 'confirmada' => 'Confirmada', 'rechazada' => 'No se pudo', 'caducada' => 'Caducada', 'cancelada' => 'Cancelada'];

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

    public function sede()
    {
        return $this->belongsTo(Sede::class);
    }

    public function profesional()
    {
        return $this->belongsTo(Profesional::class, 'profesional_preferido_id');
    }

    public function cita()
    {
        return $this->belongsTo(Cita::class);
    }

    /** Las solicitudes cuya fecha ya pasó sin respuesta caducan solas. */
    public static function caducarVencidas(): void
    {
        static::where('estado', 'pendiente')->where('fecha_preferida', '<', now(config('agendadent.zona_horaria'))->toDateString())->update(['estado' => 'caducada']);
    }
}
