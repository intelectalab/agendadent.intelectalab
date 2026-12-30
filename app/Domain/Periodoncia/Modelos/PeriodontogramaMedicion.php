<?php

namespace App\Domain\Periodoncia\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;

class PeriodontogramaMedicion extends ModeloDeEmpresa
{
    protected $table = 'periodontograma_medicion';

    public $timestamps = false;

    protected $casts = ['sangrado' => 'boolean', 'placa' => 'boolean'];
}
