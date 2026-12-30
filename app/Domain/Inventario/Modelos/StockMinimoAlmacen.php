<?php

namespace App\Domain\Inventario\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;

/** El umbral del gabinete no es el de la bodega central (§17). */
class StockMinimoAlmacen extends ModeloDeEmpresa
{
    protected $table = 'stock_minimo_almacen';

    protected $casts = ['minimo' => 'decimal:2'];
}
