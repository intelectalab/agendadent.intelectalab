<?php

namespace App\Domain\HistoriaClinica\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Atencion extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'atencion';

    protected $casts = [
        'firmada_en' => 'datetime',
        'examen_estomatologico' => 'array',
    ];

    public const TIPOS = [
        'primera_vez' => 'Primera vez',
        'continuadora' => 'Continuadora',
        'emergencia' => 'Emergencia',
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function estaFirmada(): bool
    {
        return $this->firmada_en !== null;
    }

    public function historiaClinica(): BelongsTo
    {
        return $this->belongsTo(HistoriaClinica::class);
    }

    public function profesional(): BelongsTo
    {
        return $this->belongsTo(Profesional::class);
    }

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(\App\Domain\Catalogos\Modelos\Servicio::class);
    }

    public function control()
    {
        return $this->hasOne(\App\Domain\Controles\Modelos\ControlProgramado::class, 'atencion_origen_id');
    }

    public function corrigeA(): BelongsTo
    {
        return $this->belongsTo(self::class, 'corrige_atencion_id');
    }

    public function corregidaPor(): HasOne
    {
        return $this->hasOne(self::class, 'corrige_atencion_id');
    }

    public function examenTexto(): ?string
    {
        return $this->examen_estomatologico['descripcion'] ?? null;
    }
}
