<?php

namespace App\Domain\Ortodoncia\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;

class FaseOrtodoncia extends ModeloDeEmpresa
{
    protected $table = 'fase_ortodoncia';

    public $timestamps = false;

    protected $casts = ['inicio_real_el' => 'date', 'fin_real_el' => 'date'];
}
