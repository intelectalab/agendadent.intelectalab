<?php

namespace App\Domain\Caja\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;

class ArqueoCaja extends ModeloDeEmpresa
{
    protected $table = 'arqueo_caja';

    protected $casts = ['monto_contado' => 'decimal:2', 'monto_sistema' => 'decimal:2'];

    public function diferencia(): float
    {
        return round((float) $this->monto_contado - (float) $this->monto_sistema, 2);
    }
}
