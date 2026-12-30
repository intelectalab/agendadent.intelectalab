<?php

namespace App\Domain\Esterilizacion\Modelos;

use App\Domain\Acceso\Modelos\Usuario;
use App\Support\Tenancy\ModeloDeEmpresa;

class ControlEsterilizacion extends ModeloDeEmpresa
{
    protected $table = 'control_esterilizacion';

    const UPDATED_AT = null;

    protected $casts = ['realizado_en' => 'datetime'];

    public const TIPOS = [
        'quimico_clase_1' => 'Químico clase 1', 'quimico_clase_2' => 'Químico clase 2', 'quimico_clase_3' => 'Químico clase 3',
        'quimico_clase_4' => 'Químico clase 4', 'quimico_clase_5' => 'Químico clase 5', 'quimico_clase_6' => 'Químico clase 6',
        'biologico' => 'Biológico', 'bowie_dick' => 'Bowie-Dick', 'vacio' => 'Prueba de vacío',
    ];

    public function responsable()
    {
        return $this->belongsTo(Usuario::class, 'responsable_id');
    }

    public function equipo()
    {
        return $this->belongsTo(Equipo::class);
    }

    public function ciclo()
    {
        return $this->belongsTo(Ciclo::class);
    }
}
