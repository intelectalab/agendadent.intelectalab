<?php

namespace App\Domain\Convenios\Modelos;

use App\Domain\Catalogos\Modelos\Servicio;
use App\Support\Tenancy\ModeloDeEmpresa;

class ListaPrecioItem extends ModeloDeEmpresa
{
    protected $table = 'lista_precio_item';

    protected $casts = ['precio' => 'decimal:2', 'descuento_max_porcentaje' => 'decimal:2'];

    public function lista()
    {
        return $this->belongsTo(ListaPrecio::class, 'lista_precio_id');
    }

    public function servicio()
    {
        return $this->belongsTo(Servicio::class);
    }
}
