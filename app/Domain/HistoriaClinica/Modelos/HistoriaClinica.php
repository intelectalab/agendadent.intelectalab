<?php

namespace App\Domain\HistoriaClinica\Modelos;

use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HistoriaClinica extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'historia_clinica';

    protected $casts = ['abierta_en' => 'datetime', 'ultima_atencion_en' => 'datetime'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }

    public function atenciones(): HasMany
    {
        return $this->hasMany(Atencion::class);
    }
}
