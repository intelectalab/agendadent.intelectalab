<?php

namespace App\Domain\Cobranza\Modelos;

use App\Domain\HistoriaClinica\Modelos\HistoriaClinica;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlanTratamiento extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'plan_tratamiento';

    protected $casts = ['vigente_hasta' => 'date', 'aceptado_en' => 'datetime', 'monto_total' => 'decimal:2'];

    public const ESTADOS = [
        'borrador' => 'Borrador',
        'presentado' => 'Presentado',
        'aceptado_total' => 'Aceptado',
        'aceptado_parcial' => 'Aceptado en parte',
        'rechazado' => 'Rechazado',
        'ejecutado' => 'Ejecutado',
        'anulado' => 'Anulado',
    ];

    public const ACEPTADOS = ['aceptado_total', 'aceptado_parcial', 'ejecutado'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function historiaClinica(): BelongsTo
    {
        return $this->belongsTo(HistoriaClinica::class);
    }

    public function profesional(): BelongsTo
    {
        return $this->belongsTo(Profesional::class, 'profesional_responsable_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PlanItem::class)->orderBy('id');
    }

    public function cuotas(): HasMany
    {
        return $this->hasMany(Cuota::class)->orderBy('numero');
    }

    public function esEditable(): bool
    {
        return in_array($this->estado, ['borrador', 'presentado'], true);
    }

    public function estaAceptado(): bool
    {
        return in_array($this->estado, self::ACEPTADOS, true);
    }

    /** Total presupuestado: suma de ítems no rechazados ni anulados. Mientras es borrador, se calcula. */
    public function totalPresupuesto(): string
    {
        return $this->monto_total ?? number_format($this->items->whereNotIn('estado', ['rechazado', 'anulado'])->sum(fn ($i) => $i->subtotal()), 2, '.', '');
    }

    /** Pagado: suma de aplicaciones a sus cuotas. Derivado, nunca almacenado (2.7). */
    public function pagado(): float
    {
        return (float) PagoAplicacion::whereIn('cuota_id', $this->cuotas()->select('id'))->sum('monto');
    }

    public function saldo(): float
    {
        if (! $this->estaAceptado()) {
            return 0.0;
        }

        return round((float) $this->cuotas->where('estado', '!=', 'condonada')->sum('monto') - $this->pagado(), 2);
    }
}
