<?php

namespace App\Domain\Gastos\Acciones;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Caja\Modelos\SesionCaja;
use App\Domain\Gastos\Modelos\Gasto;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegistrarGasto
{
    public function ejecutar(array $datos, int $sedeId, Usuario $usuario, ?UploadedFile $documento = null): Gasto
    {
        $subtotal = round((float) $datos['subtotal'], 2);
        $igv = round((float) ($datos['igv'] ?? 0), 2);
        $pagado = (bool) ($datos['pagado'] ?? false);
        $desdeCaja = $pagado && ($datos['desde_caja'] ?? false) && $datos['forma_pago'] === 'efectivo';

        $sesion = null;
        if ($desdeCaja) {
            $sesion = SesionCaja::abiertaEnSede($sedeId);
            if (! $sesion) {
                throw ValidationException::withMessages(['desde_caja' => 'No hay una caja abierta en esta sede. Ábrela o registra el gasto sin sacar el efectivo de la caja.']);
            }
            $efectivo = $sesion->montosSistema()['efectivo'] ?? 0;
            if ($subtotal + $igv > $efectivo) {
                throw ValidationException::withMessages(['desde_caja' => 'En la caja solo hay '.soles($efectivo).' en efectivo.']);
            }
        }

        $ruta = $documento?->store('gastos/'.$usuario->empresa_id, 'local');

        try {
            return DB::transaction(fn () => Gasto::create([
                'sede_id' => $sedeId,
                'categoria_id' => $datos['categoria_id'],
                'proveedor_ruc' => ($datos['proveedor_ruc'] ?? null) ?: null,
                'proveedor_nombre' => $datos['proveedor_nombre'],
                'descripcion' => $datos['descripcion'] ?? null,
                'tipo_comprobante' => $datos['tipo_comprobante'],
                'serie' => $datos['serie'] ?? null,
                'numero' => $datos['numero'] ?? null,
                'emitido_el' => $datos['emitido_el'],
                'subtotal' => $subtotal,
                'igv' => $igv,
                'total' => round($subtotal + $igv, 2),
                'forma_pago' => $datos['forma_pago'],
                'pagado_el' => $pagado ? ($datos['pagado_el'] ?? now(config('agendadent.zona_horaria'))->toDateString()) : null,
                'estado' => $pagado ? 'pagado' : 'registrado',
                'sesion_caja_id' => $sesion?->id,
                'documento_ruta' => $ruta,
                'usuario_id' => $usuario->id,
            ]));
        } catch (QueryException $e) {
            throw ValidationException::withMessages(['desde_caja' => 'La caja se cerró mientras registrabas el gasto. Vuelve a intentarlo.']);
        }
    }

    public function pagar(Gasto $gasto, string $fecha): void
    {
        abort_unless($gasto->estado === 'registrado', 409, 'Solo se paga un gasto pendiente.');
        $gasto->update(['estado' => 'pagado', 'pagado_el' => $fecha]);
    }

    public function anular(Gasto $gasto, string $motivo): void
    {
        abort_if($gasto->estado === 'anulado', 409, 'El gasto ya está anulado.');
        if ($gasto->sesionCaja?->estado === 'cerrada') {
            throw ValidationException::withMessages(['motivo' => 'Este gasto salió de una caja ya cerrada y no se puede anular.']);
        }
        $gasto->update(['estado' => 'anulado', 'motivo_anulacion' => $motivo]);
    }
}
