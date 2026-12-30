<?php

namespace App\Domain\Inventario\Modelos;

use App\Domain\Catalogos\Modelos\Servicio;
use App\Support\Tenancy\ModeloDeEmpresa;

/** Receta de insumos de un procedimiento (§24). */
class ServicioInsumo extends ModeloDeEmpresa
{
    protected $table = 'servicio_insumo';

    protected $casts = ['cantidad' => 'decimal:2', 'obligatorio' => 'boolean'];

    public function servicio()
    {
        return $this->belongsTo(Servicio::class);
    }

    public function producto()
    {
        return $this->belongsTo(Producto::class);
    }
}
