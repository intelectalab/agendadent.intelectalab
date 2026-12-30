<?php

namespace App\Domain\Agenda\Modelos;

use App\Domain\Catalogos\Modelos\Servicio;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ModeloDeEmpresa;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class ListaEspera extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'lista_espera';

    protected $casts = ['disponible_desde' => 'date', 'disponible_hasta' => 'date', 'registrada_el' => 'datetime'];

    public const TURNOS = ['cualquiera' => 'Cualquier hora', 'manana' => 'Mañana', 'tarde' => 'Tarde'];

    public const ESTADOS = ['activa' => 'Esperando', 'agendada' => 'Agendada', 'vencida' => 'Vencida', 'cancelada' => 'Cancelada'];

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

    public function profesional()
    {
        return $this->belongsTo(Profesional::class);
    }

    public function servicio()
    {
        return $this->belongsTo(Servicio::class);
    }

    public function cita()
    {
        return $this->belongsTo(Cita::class);
    }

    /** ¿Calza con un espacio libre? Fecha dentro de su rango, turno y profesional (o cualquiera). */
    public function calzaCon(CarbonInterface $inicio, ?int $profesionalId): bool
    {
        $fecha = $inicio->toDateString();
        if ($this->disponible_desde->toDateString() > $fecha || ($this->disponible_hasta && $this->disponible_hasta->toDateString() < $fecha)) {
            return false;
        }
        if ($this->profesional_id && $profesionalId && $this->profesional_id !== $profesionalId) {
            return false;
        }

        return match ($this->turno) {
            'manana' => (int) $inicio->format('H') < 13,
            'tarde' => (int) $inicio->format('H') >= 13,
            default => true,
        };
    }

    /** Las que ya pasaron su fecha límite quedan vencidas. */
    public static function vencerPasadas(): void
    {
        self::where('estado', 'activa')->whereNotNull('disponible_hasta')
            ->where('disponible_hasta', '<', now(config('agendadent.zona_horaria'))->toDateString())
            ->update(['estado' => 'vencida']);
    }
}
