<?php

namespace App\Domain\Convenios\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class ListaPrecio extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'lista_precio';

    protected $casts = ['vigente_desde' => 'date', 'vigente_hasta' => 'date', 'activa' => 'boolean'];

    public const TIPOS = [
        'particular' => 'Particular',
        'convenio_corporativo' => 'Convenio corporativo',
        'eps' => 'EPS',
        'iafas' => 'IAFAS',
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function items()
    {
        return $this->hasMany(ListaPrecioItem::class);
    }

    public function convenios()
    {
        return $this->hasMany(Convenio::class);
    }

    public function vigenteEl(string $fecha): bool
    {
        return $this->activa && $this->vigente_desde->toDateString() <= $fecha
            && (! $this->vigente_hasta || $this->vigente_hasta->toDateString() >= $fecha);
    }
}
