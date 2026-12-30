<?php

namespace App\Domain\Esterilizacion\Modelos;

use App\Domain\Acceso\Modelos\Usuario;
use App\Support\Tenancy\ModeloDeEmpresa;

class Mantenimiento extends ModeloDeEmpresa
{
    protected $table = 'equipo_mantenimiento';

    const UPDATED_AT = null;

    protected $casts = ['realizado_el' => 'date', 'proxima_el' => 'date'];

    public const TIPOS = ['calibracion' => 'Calibración', 'reparacion' => 'Reparación', 'mantenimiento' => 'Mantenimiento preventivo', 'cambio' => 'Cambio de pieza o equipo'];

    public function usuario()
    {
        return $this->belongsTo(Usuario::class);
    }
}
