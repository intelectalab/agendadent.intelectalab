<?php

namespace Database\Seeders\Catalogos;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Catálogo de hallazgos del odontograma, NTS 188-MINSA/DGIESP-2022.
 *
 * DECISIÓN ABIERTA (bloqueante): el contenido literal de la nomenclatura debe
 * extraerse del texto oficial de la norma. NO se inventan códigos, nombres,
 * siglas ni representaciones (CLAUDE.md 2.4 y §5).
 *
 * Para cargarlo: colocar el archivo transcrito y revisado del texto oficial en
 * database/seeders/catalogos/datos/nts188-hallazgos.csv con las columnas
 * codigo,nombre,color,ambito,sigla,vigente_desde. Mientras no exista, este
 * seeder no carga nada y lo avisa.
 */
class CatalogoHallazgoNts188Seeder extends Seeder
{
    public const NORMA = 'NTS 188-MINSA/DGIESP-2022';

    public function run(): void
    {
        $archivo = database_path('seeders/catalogos/datos/nts188-hallazgos.csv');

        if (! is_file($archivo)) {
            $this->command?->warn('DECISIÓN ABIERTA: catálogo NTS 188 sin cargar. Falta el texto oficial de la norma.');

            return;
        }

        $lineas = array_map('str_getcsv', file($archivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        $cabecera = array_shift($lineas);

        foreach ($lineas as $linea) {
            $fila = array_combine($cabecera, $linea);
            DB::table('catalogo_hallazgo')->updateOrInsert(
                ['codigo' => $fila['codigo'], 'vigente_desde' => $fila['vigente_desde']],
                [
                    'nombre' => $fila['nombre'],
                    'color' => $fila['color'],
                    'ambito' => $fila['ambito'],
                    'sigla' => $fila['sigla'] ?: null,
                    'norma' => self::NORMA,
                ],
            );
        }
    }
}
