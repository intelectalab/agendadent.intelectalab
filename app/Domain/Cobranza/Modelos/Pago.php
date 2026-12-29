<?php

namespace App\Domain\Cobranza\Modelos;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Caja\Modelos\SesionCaja;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pago extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'pago';

    protected $casts = ['monto' => 'decimal:2', 'recibido_en' => 'datetime'];

    public const MEDIOS = [
        'efectivo' => 'Efectivo',
        'tarjeta' => 'Tarjeta',
        'transferencia' => 'Transferencia',
        'billetera' => 'Yape / Plin',
        'nota_credito' => 'Nota de crédito',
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

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    public function sesionCaja(): BelongsTo
    {
        return $this->belongsTo(SesionCaja::class);
    }

    public function aplicaciones(): HasMany
    {
        return $this->hasMany(PagoAplicacion::class);
    }

    public function numeroFormateado(): string
    {
        return sprintf('CP-%06d', $this->numero_constancia);
    }
}
