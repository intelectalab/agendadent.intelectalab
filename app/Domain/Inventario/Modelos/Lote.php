<?php

namespace App\Domain\Inventario\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;

class Lote extends ModeloDeEmpresa
{
    protected $table = 'lote';

    protected $casts = ['vence_el' => 'date', 'cantidad_disponible' => 'decimal:2'];

    public function producto()
    {
        return $this->belongsTo(Producto::class);
    }

    public function almacen()
    {
        return $this->belongsTo(Almacen::class);
    }

    public function movimientos()
    {
        return $this->hasMany(MovimientoInventario::class)->orderByDesc('id');
    }

    public function estadoVencimiento(): ?string
    {
        if (! $this->vence_el) {
            return null;
        }
        $hoy = now(config('agendadent.zona_horaria'))->startOfDay();
        if ($this->vence_el->lt($hoy)) {
            return 'vencido';
        }

        return $this->vence_el->lte($hoy->copy()->addDays(config('agendadent.inventario.dias_alerta_vencimiento'))) ? 'por_vencer' : null;
    }
}
