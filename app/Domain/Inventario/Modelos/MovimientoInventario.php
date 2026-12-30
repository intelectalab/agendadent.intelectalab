<?php

namespace App\Domain\Inventario\Modelos;

use App\Domain\Acceso\Modelos\Usuario;
use App\Support\Tenancy\ModeloDeEmpresa;

class MovimientoInventario extends ModeloDeEmpresa
{
    protected $table = 'movimiento_inventario';

    protected $casts = ['cantidad' => 'decimal:2'];

    public const TIPOS = ['ingreso' => 'Ingreso', 'salida' => 'Salida', 'ajuste' => 'Ajuste', 'merma' => 'Merma', 'transferencia' => 'Transferencia'];

    public function lote()
    {
        return $this->belongsTo(Lote::class);
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class);
    }

    public function loteDestino()
    {
        return $this->belongsTo(Lote::class, 'lote_destino_id');
    }

    public function almacenOrigen()
    {
        return $this->belongsTo(Almacen::class, 'almacen_origen_id');
    }

    public function almacenDestino()
    {
        return $this->belongsTo(Almacen::class, 'almacen_destino_id');
    }

    /** Efecto sobre el stock, con signo. En una transferencia depende del extremo que se mira. */
    public function efecto(?int $loteId = null): float
    {
        if ($this->tipo === 'transferencia') {
            return $loteId !== null && $loteId === $this->lote_destino_id ? (float) $this->cantidad : -(float) $this->cantidad;
        }

        return in_array($this->tipo, ['ingreso', 'ajuste'], true) ? (float) $this->cantidad : -(float) $this->cantidad;
    }
}
