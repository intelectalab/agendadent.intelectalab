<?php

namespace App\Domain\Cobranza\Modelos;

use App\Domain\Catalogos\Modelos\Servicio;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanItem extends ModeloDeEmpresa
{
    protected $table = 'plan_item';

    protected $casts = ['precio_unitario' => 'decimal:2', 'ejecutado_en' => 'datetime', 'insumos_registrados_en' => 'datetime'];

    public const ESTADOS = [
        'propuesto' => 'Propuesto',
        'aceptado' => 'Aceptado',
        'rechazado' => 'No aceptado',
        'ejecutado' => 'Ejecutado',
        'anulado' => 'Anulado',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PlanTratamiento::class, 'plan_tratamiento_id');
    }

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(Servicio::class, 'procedimiento_id');
    }

    public function profesional(): BelongsTo
    {
        return $this->belongsTo(Profesional::class, 'profesional_asignado_id');
    }

    public function ejecutadoPor(): BelongsTo
    {
        return $this->belongsTo(Profesional::class, 'ejecutado_por_id');
    }

    public function atencion(): BelongsTo
    {
        return $this->belongsTo(\App\Domain\HistoriaClinica\Modelos\Atencion::class);
    }

    public function subtotal(): float
    {
        return round((float) $this->precio_unitario * $this->cantidad, 2);
    }
}
