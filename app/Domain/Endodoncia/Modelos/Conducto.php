<?php

namespace App\Domain\Endodoncia\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;

class Conducto extends ModeloDeEmpresa
{
    protected $table = 'conducto';

    public $timestamps = false;

    protected $casts = ['obturado' => 'boolean', 'longitud_trabajo_mm' => 'decimal:1'];
}
