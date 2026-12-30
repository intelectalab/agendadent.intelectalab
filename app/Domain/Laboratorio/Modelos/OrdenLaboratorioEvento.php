<?php

namespace App\Domain\Laboratorio\Modelos;

use App\Domain\Acceso\Modelos\Usuario;
use App\Support\Tenancy\ModeloDeEmpresa;

class OrdenLaboratorioEvento extends ModeloDeEmpresa
{
    protected $table = 'orden_laboratorio_evento';

    public $timestamps = false;

    protected $casts = ['ocurrio_en' => 'datetime'];

    public function usuario()
    {
        return $this->belongsTo(Usuario::class);
    }
}
