<?php

namespace App\Domain\Inventario\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Producto extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'producto';

    protected $casts = ['controlado' => 'boolean', 'requiere_receta' => 'boolean', 'activo' => 'boolean', 'stock_minimo' => 'decimal:2'];

    public const UNIDADES = ['unidad' => 'Unidad', 'caja' => 'Caja', 'frasco' => 'Frasco', 'tubo' => 'Tubo', 'jeringa' => 'Jeringa', 'carpule' => 'Carpule', 'sobre' => 'Sobre', 'par' => 'Par', 'ml' => 'ml', 'g' => 'g'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function lotes()
    {
        return $this->hasMany(Lote::class);
    }
}
