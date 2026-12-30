<?php

namespace App\Domain\Endodoncia\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;

class PruebaVitalidad extends ModeloDeEmpresa
{
    protected $table = 'prueba_vitalidad';

    public const TIPOS = ['frio' => 'Frío', 'calor' => 'Calor', 'electrica' => 'Eléctrica', 'percusion_vertical' => 'Percusión vertical', 'percusion_horizontal' => 'Percusión horizontal', 'palpacion' => 'Palpación'];

    public const RESULTADOS = ['normal' => 'Normal', 'exagerada' => 'Exagerada', 'disminuida' => 'Disminuida', 'negativa' => 'Negativa', 'dolorosa' => 'Dolorosa', 'no_dolorosa' => 'No dolorosa'];
}
