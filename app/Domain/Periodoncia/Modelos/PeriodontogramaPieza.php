<?php

namespace App\Domain\Periodoncia\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;

class PeriodontogramaPieza extends ModeloDeEmpresa
{
    protected $table = 'periodontograma_pieza';

    public $timestamps = false;

    protected $casts = ['ausente' => 'boolean'];
}
