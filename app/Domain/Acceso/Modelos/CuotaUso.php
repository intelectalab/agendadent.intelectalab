<?php

namespace App\Domain\Acceso\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;

class CuotaUso extends ModeloDeEmpresa
{
    protected $table = 'cuota_uso';

    protected $casts = ['agotada_avisada_en' => 'datetime'];

    public function usuario()
    {
        return $this->belongsTo(Usuario::class);
    }
}
