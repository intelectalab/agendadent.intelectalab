<?php

namespace App\Domain\Ortodoncia\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;

class Aparatologia extends ModeloDeEmpresa
{
    protected $table = 'aparatologia_instalada';

    public $timestamps = false;

    protected $casts = ['instalado_en' => 'datetime', 'retirado_en' => 'datetime'];

    public const DISPOSITIVOS = [
        'bracket' => 'Bracket', 'tubo' => 'Tubo', 'banda' => 'Banda', 'boton' => 'Botón', 'arco' => 'Arco', 'placa' => 'Placa',
        'expansor' => 'Expansor', 'retenedor_fijo' => 'Retenedor fijo', 'retenedor_removible' => 'Retenedor removible', 'alineador' => 'Alineador',
    ];

    public const MOTIVOS_RETIRO = ['fin_tratamiento' => 'Fin de tratamiento', 'descementado' => 'Descementado', 'fractura' => 'Fractura', 'cambio_plan' => 'Cambio de plan'];
}
