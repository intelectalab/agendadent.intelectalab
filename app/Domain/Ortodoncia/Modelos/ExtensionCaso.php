<?php

namespace App\Domain\Ortodoncia\Modelos;

use App\Domain\Acceso\Modelos\Usuario;
use App\Support\Tenancy\ModeloDeEmpresa;

class ExtensionCaso extends ModeloDeEmpresa
{
    protected $table = 'caso_ortodoncia_extension';

    protected $casts = ['fin_anterior_el' => 'date', 'fin_nuevo_el' => 'date'];

    public function usuario()
    {
        return $this->belongsTo(Usuario::class);
    }
}
