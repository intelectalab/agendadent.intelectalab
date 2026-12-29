<?php

namespace App\Domain\Cobranza\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cuota extends ModeloDeEmpresa
{
    protected $table = 'cuota';

    protected $casts = ['vence_el' => 'date', 'monto' => 'decimal:2'];

    public const ESTADOS = [
        'pendiente' => 'Pendiente',
        'parcial' => 'Pago parcial',
        'pagada' => 'Pagada',
        'vencida' => 'Vencida',
        'condonada' => 'Condonada',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PlanTratamiento::class, 'plan_tratamiento_id');
    }

    public function aplicaciones(): HasMany
    {
        return $this->hasMany(PagoAplicacion::class);
    }

    /** Usa aplicaciones_sum_monto si la consulta lo trajo con withSum. */
    public function pagado(): float
    {
        return round((float) ($this->aplicaciones_sum_monto ?? $this->aplicaciones()->sum('monto')), 2);
    }

    public function saldo(): float
    {
        return $this->estado === 'condonada' ? 0.0 : round((float) $this->monto - $this->pagado(), 2);
    }

    /** Estado que se muestra: una cuota con saldo y fecha pasada se ve vencida. */
    public function estadoVisible(): string
    {
        if (in_array($this->estado, ['pendiente', 'parcial'], true) && $this->vence_el->isBefore(today(config('agendadent.zona_horaria')))) {
            return 'vencida';
        }

        return $this->estado;
    }
}
