<?php

namespace App\Domain\Inventario\Modelos;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Empresa\Modelos\Sede;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

/** Ubicación física del stock: la bodega central no es el cajón del gabinete (§17). */
class Almacen extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'almacen';

    protected $casts = ['activo' => 'boolean'];

    public const TIPOS = [
        'central' => 'Central',
        'gabinete' => 'Gabinete',
        'esterilizacion' => 'Esterilización',
        'laboratorio' => 'Laboratorio',
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function sede()
    {
        return $this->belongsTo(Sede::class);
    }

    public function responsable()
    {
        return $this->belongsTo(Usuario::class, 'responsable_id');
    }

    public function lotes()
    {
        return $this->hasMany(Lote::class);
    }

    public static function centralDe(int $sedeId): self
    {
        return self::firstOrCreate(['sede_id' => $sedeId, 'tipo' => 'central'], ['nombre' => 'Almacén central', 'activo' => true]);
    }
}
