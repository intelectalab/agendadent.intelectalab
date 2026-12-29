<?php

namespace App\Domain\Agenda\Modelos;

use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Cita extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'cita';

    protected $casts = [
        'inicia_en' => 'datetime',
        'termina_en' => 'datetime',
        'llego_el' => 'datetime',
        'paso_a_sillon_el' => 'datetime',
    ];

    public const ESTADOS = [
        'programada' => 'Programada',
        'confirmada' => 'Confirmada',
        'en_sala_espera' => 'En sala de espera',
        'en_atencion' => 'En atención',
        'atendida' => 'Atendida',
        'no_asistio' => 'No asistió',
        'cancelada' => 'Cancelada',
    ];

    /** Estados en los que la cita ocupa el sillón. */
    public const VIGENTES = ['programada', 'confirmada', 'en_sala_espera', 'en_atencion', 'atendida'];

    /** Transiciones permitidas: estado actual => estados a los que puede pasar. */
    public const TRANSICIONES = [
        'programada' => ['confirmada', 'en_sala_espera', 'cancelada', 'no_asistio'],
        'confirmada' => ['en_sala_espera', 'cancelada', 'no_asistio'],
        'en_sala_espera' => ['en_atencion', 'cancelada'],
        'en_atencion' => ['atendida'],
        'atendida' => [],
        'no_asistio' => [],
        'cancelada' => [],
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }

    public function profesional(): BelongsTo
    {
        return $this->belongsTo(Profesional::class);
    }

    public function sillon(): BelongsTo
    {
        return $this->belongsTo(Sillon::class);
    }

    public function atencion(): HasOne
    {
        return $this->hasOne(Atencion::class);
    }

    public function puedePasarA(string $estado): bool
    {
        return in_array($estado, self::TRANSICIONES[$this->estado] ?? [], true);
    }

    /** Minutos de espera, derivados (modelo-datos §25). Nunca se almacenan. */
    public function minutosDeEspera(): ?int
    {
        if (! $this->llego_el) {
            return null;
        }

        return max(0, (int) $this->llego_el->diffInMinutes($this->paso_a_sillon_el ?? now()));
    }

    public function esEditable(): bool
    {
        return in_array($this->estado, ['programada', 'confirmada'], true);
    }
}
