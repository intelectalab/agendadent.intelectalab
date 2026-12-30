<?php

namespace App\Domain\Estetica\Modelos;

use App\Domain\Inventario\Modelos\Lote;
use App\Domain\Inventario\Modelos\Producto;
use App\Support\Tenancy\ModeloDeEmpresa;

class SesionEsteticaInsumo extends ModeloDeEmpresa
{
    protected $table = 'sesion_estetica_insumo';

    public function sesion()
    {
        return $this->belongsTo(SesionEstetica::class, 'sesion_estetica_id');
    }

    public function producto()
    {
        return $this->belongsTo(Producto::class);
    }

    public function lote()
    {
        return $this->belongsTo(Lote::class);
    }
}
