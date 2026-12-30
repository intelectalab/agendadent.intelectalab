<?php

namespace App\Domain\Comisiones\Modelos;

use App\Domain\Cobranza\Modelos\PlanItem;
use App\Support\Tenancy\ModeloDeEmpresa;

class ComisionProfesional extends ModeloDeEmpresa
{
    protected $table = 'comision_profesional';

    protected $casts = ['monto_bruto' => 'decimal:2', 'costo_laboratorio' => 'decimal:2', 'costo_insumos' => 'decimal:2', 'fraccion_cobrada' => 'decimal:4', 'monto_devengado' => 'decimal:2'];

    public function planItem()
    {
        return $this->belongsTo(PlanItem::class);
    }

    public function liquidacion()
    {
        return $this->belongsTo(Liquidacion::class);
    }

    public function regla()
    {
        return $this->belongsTo(ReglaComision::class, 'regla_id');
    }
}
