<?php

namespace App\Domain\Recetas\Modelos;

use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Receta extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'receta';

    protected $casts = ['firmada_en' => 'datetime'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function atencion(): BelongsTo
    {
        return $this->belongsTo(Atencion::class);
    }

    public function profesional(): BelongsTo
    {
        return $this->belongsTo(Profesional::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(RecetaItem::class)->orderBy('id');
    }

    public function estaFirmada(): bool
    {
        return $this->firmada_en !== null;
    }
}
