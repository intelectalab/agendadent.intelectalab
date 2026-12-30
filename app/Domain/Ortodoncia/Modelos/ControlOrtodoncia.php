<?php

namespace App\Domain\Ortodoncia\Modelos;

use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Support\Tenancy\ModeloDeEmpresa;

class ControlOrtodoncia extends ModeloDeEmpresa
{
    protected $table = 'control_ortodoncia';

    protected $casts = ['proximo_control_el' => 'date'];

    public const ADHERENCIA = ['buena' => 'Buena', 'regular' => 'Regular', 'deficiente' => 'Deficiente'];

    public function atencion()
    {
        return $this->belongsTo(Atencion::class);
    }

    public function fase()
    {
        return $this->belongsTo(FaseOrtodoncia::class);
    }
}
