<?php

namespace App\Domain\Caja\Acciones;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Caja\Modelos\SesionCaja;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Apertura y cierre de caja (CLAUDE.md 2.15, docs/modelo-datos.md §14). */
class OperarCaja
{
    public function abrir(int $sedeId, float $montoApertura, Usuario $usuario): SesionCaja
    {
        if (SesionCaja::abiertaEnSede($sedeId)) {
            throw ValidationException::withMessages(['monto_apertura' => 'Ya hay una caja abierta en esta sede.']);
        }
        try {
            return SesionCaja::create([
                'sede_id' => $sedeId,
                'abierta_en' => now(),
                'usuario_apertura_id' => $usuario->id,
                'monto_apertura' => $montoApertura,
                'estado' => 'abierta',
            ]);
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'sesion_caja_una_abierta_por_sede')) {
                throw ValidationException::withMessages(['monto_apertura' => 'Ya hay una caja abierta en esta sede.']);
            }
            throw $e;
        }
    }

    /**
     * El cajero declara lo contado por medio. El sistema calcula lo esperado.
     * Si no cuadra, se cierra igual, con el motivo escrito.
     *
     * @param  array<string, float>  $contado
     */
    public function cerrar(SesionCaja $sesion, array $contado, ?string $motivo, Usuario $usuario): SesionCaja
    {
        return DB::transaction(function () use ($sesion, $contado, $motivo, $usuario) {
            $sesion = SesionCaja::whereKey($sesion->id)->lockForUpdate()->firstOrFail();
            if ($sesion->estado !== 'abierta') {
                throw ValidationException::withMessages(['contado' => 'Esta caja ya fue cerrada.']);
            }

            $sistema = $sesion->montosSistema();
            $medios = array_unique([...array_keys($sistema), ...array_keys($contado)]);
            $hayDiferencia = false;
            foreach ($medios as $medio) {
                if (round(($contado[$medio] ?? 0) - ($sistema[$medio] ?? 0), 2) != 0) {
                    $hayDiferencia = true;
                }
            }
            if ($hayDiferencia && blank($motivo)) {
                throw ValidationException::withMessages(['motivo' => 'Lo contado no coincide con lo registrado. Escribe el motivo de la diferencia para cerrar.']);
            }

            foreach ($medios as $medio) {
                $sesion->arqueos()->create([
                    'medio_pago' => $medio,
                    'monto_contado' => $contado[$medio] ?? 0,
                    'monto_sistema' => $sistema[$medio] ?? 0,
                    'motivo_diferencia' => $hayDiferencia ? $motivo : null,
                ]);
            }
            $sesion->update(['estado' => 'cerrada', 'cerrada_en' => now(), 'usuario_cierre_id' => $usuario->id]);

            return $sesion;
        });
    }
}
