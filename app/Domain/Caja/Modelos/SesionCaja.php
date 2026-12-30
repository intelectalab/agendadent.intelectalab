<?php

namespace App\Domain\Caja\Modelos;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Cobranza\Modelos\Pago;
use App\Domain\Empresa\Modelos\Sede;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SesionCaja extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'sesion_caja';

    protected $casts = ['abierta_en' => 'datetime', 'cerrada_en' => 'datetime', 'monto_apertura' => 'decimal:2'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class);
    }

    public function abiertaPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_apertura_id');
    }

    public function cerradaPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_cierre_id');
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class)->orderBy('recibido_en');
    }

    public function gastos(): HasMany
    {
        return $this->hasMany(\App\Domain\Gastos\Modelos\Gasto::class)->orderBy('creado_en');
    }

    /** Efectivo que salió de la caja para pagar gastos (los anulados no cuentan). */
    public function egresosEfectivo(): float
    {
        return round((float) $this->gastos()->reorder()->where('estado', '!=', 'anulado')->sum('total'), 2);
    }

    public function arqueos(): HasMany
    {
        return $this->hasMany(ArqueoCaja::class);
    }

    public static function abiertaEnSede(?int $sedeId): ?self
    {
        return $sedeId ? self::where('sede_id', $sedeId)->where('estado', 'abierta')->first() : null;
    }

    /**
     * Lo que el sistema espera por medio de pago: apertura más efectivo recibido menos gastos pagados desde la caja,
     * y lo recibido en cada otro medio. Derivado de los pagos, nunca capturado.
     *
     * @return array<string, float>
     */
    public function montosSistema(): array
    {
        $porMedio = $this->pagos()->reorder()->selectRaw('medio, SUM(monto) AS total')->groupBy('medio')->pluck('total', 'medio');
        $montos = ['efectivo' => round((float) $this->monto_apertura + (float) ($porMedio['efectivo'] ?? 0) - $this->egresosEfectivo(), 2)];
        foreach ($porMedio as $medio => $total) {
            if ($medio !== 'efectivo') {
                $montos[$medio] = round((float) $total, 2);
            }
        }

        return $montos;
    }

    public function diferenciaTotal(): float
    {
        return round($this->arqueos->sum(fn ($a) => (float) $a->monto_contado - (float) $a->monto_sistema), 2);
    }
}
