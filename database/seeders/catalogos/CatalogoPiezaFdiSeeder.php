<?php

namespace Database\Seeders\Catalogos;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Numeración FDI de dos dígitos (ISO 3950), CLAUDE.md 2.4.
 * Cuadrantes 1–4: dentición permanente, piezas 1 a 8.
 * Cuadrantes 5–8: dentición decidua, piezas 1 a 5.
 *
 * DECISIÓN ABIERTA: piezas supernumerarias. La FDI no les asigna número y el
 * plan de pruebas exige a la vez soportarlas y rechazar la pieza 19. Se resuelve
 * con el texto de la NTS 188; hasta entonces no se agregan códigos.
 */
class CatalogoPiezaFdiSeeder extends Seeder
{
    public function run(): void
    {
        $filas = [];

        foreach ([1, 2, 3, 4] as $cuadrante) {
            foreach (range(1, 8) as $pieza) {
                $filas[] = $this->fila($cuadrante, $pieza, 'permanente');
            }
        }

        foreach ([5, 6, 7, 8] as $cuadrante) {
            foreach (range(1, 5) as $pieza) {
                $filas[] = $this->fila($cuadrante, $pieza, 'decidua');
            }
        }

        DB::table('catalogo_pieza_fdi')->upsert($filas, ['codigo']);
    }

    private function fila(int $cuadrante, int $pieza, string $denticion): array
    {
        return [
            'codigo' => $cuadrante * 10 + $pieza,
            'cuadrante' => $cuadrante,
            'denticion' => $denticion,
            'vigente_desde' => '2000-01-01',
            'vigente_hasta' => null,
        ];
    }
}
