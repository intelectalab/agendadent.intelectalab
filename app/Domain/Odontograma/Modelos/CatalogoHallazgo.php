<?php

namespace App\Domain\Odontograma\Modelos;

use Illuminate\Database\Eloquent\Model;

/** Catálogo de hallazgos (común a todas las empresas, sin empresa_id). Lista cerrada. */
class CatalogoHallazgo extends Model
{
    protected $table = 'catalogo_hallazgo';

    public $timestamps = false;

    protected $guarded = [];

    public function scopeVigentes($q)
    {
        return $q->whereNull('vigente_hasta')->orderBy('nombre');
    }

    public function esDemostracion(): bool
    {
        return str_starts_with($this->codigo, 'DEMO-');
    }

    /** Texto corto para el recuadro: la sigla si la norma la define, si no el nombre recortado. */
    public function corto(): string
    {
        return $this->sigla ?: mb_strimwidth($this->nombre, 0, 9, '…');
    }
}
