<?php

namespace App\Domain\Gastos\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;

class CategoriaGasto extends ModeloDeEmpresa
{
    protected $table = 'categoria_gasto';

    protected $casts = ['activo' => 'boolean'];

    public const TIPOS = ['fijo' => 'Fijo', 'variable' => 'Variable'];

    /** Semilla sugerida de docs/modelo-datos.md §14. */
    public const SEMILLA = [
        ['Alquiler', 'fijo'], ['Servicios (luz, agua, internet)', 'fijo'], ['Personal', 'fijo'],
        ['Insumos odontológicos', 'variable'], ['Laboratorio', 'variable'], ['Mantenimiento de equipos', 'variable'],
        ['Publicidad', 'variable'], ['Impuestos y tasas', 'variable'], ['Honorarios profesionales', 'variable'], ['Otros', 'variable'],
    ];

    /** Crea la semilla la primera vez que la clínica usa gastos. */
    public static function asegurarSemilla(): void
    {
        if (static::query()->exists()) {
            return;
        }
        foreach (self::SEMILLA as [$nombre, $tipo]) {
            static::create(['nombre' => $nombre, 'tipo' => $tipo]);
        }
    }
}
