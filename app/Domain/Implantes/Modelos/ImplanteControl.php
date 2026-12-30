<?php

namespace App\Domain\Implantes\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;

class ImplanteControl extends ModeloDeEmpresa
{
    protected $table = 'implante_control';

    protected $casts = ['fecha' => 'date', 'sangrado_perimplantario' => 'boolean'];

    public const ESTABILIDAD = ['firme' => 'Firme', 'movilidad_leve' => 'Movilidad leve', 'movil' => 'Móvil'];
}
