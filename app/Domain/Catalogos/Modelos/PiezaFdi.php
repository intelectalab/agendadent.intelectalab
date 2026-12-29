<?php

namespace App\Domain\Catalogos\Modelos;

use Illuminate\Database\Eloquent\Model;

/** Catálogo de referencia común a todas las empresas (sin empresa_id). */
class PiezaFdi extends Model
{
    protected $table = 'catalogo_pieza_fdi';

    protected $primaryKey = 'codigo';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    public static function esValida(int $codigo): bool
    {
        return static::query()
            ->where('codigo', $codigo)
            ->whereNull('vigente_hasta')
            ->exists();
    }
}
