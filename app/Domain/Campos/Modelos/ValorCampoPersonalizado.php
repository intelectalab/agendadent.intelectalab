<?php

namespace App\Domain\Campos\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;

class ValorCampoPersonalizado extends ModeloDeEmpresa
{
    protected $table = 'valor_campo_personalizado';

    public function campo()
    {
        return $this->belongsTo(CampoPersonalizado::class, 'campo_id');
    }
}
