<?php

namespace App\Domain\Inventario\Acciones;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Inventario\Modelos\Almacen;
use App\Domain\Inventario\Modelos\Lote;
use App\Domain\Inventario\Modelos\MovimientoInventario;
use App\Domain\Inventario\Modelos\Producto;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MoverInventario
{
    /** Ingreso de mercadería: crea el lote (o suma al mismo lote de la sede) y su movimiento. */
    public function ingresar(Producto $producto, int $sedeId, ?string $numeroLote, ?string $venceEl, float $cantidad, Usuario $usuario, ?string $motivo = null, ?float $costoUnitario = null, ?int $almacenId = null): Lote
    {
        if ($producto->controlado && (blank($numeroLote) || blank($venceEl))) {
            throw ValidationException::withMessages(['numero_lote' => 'Este producto es controlado: indica el número de lote y el vencimiento.']);
        }
        if ($cantidad <= 0) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad debe ser mayor que cero.']);
        }

        return DB::transaction(function () use ($producto, $sedeId, $numeroLote, $venceEl, $cantidad, $usuario, $motivo, $costoUnitario, $almacenId) {
            $almacen = $almacenId ? Almacen::where('sede_id', $sedeId)->findOrFail($almacenId) : Almacen::centralDe($sedeId);
            $lote = Lote::firstOrCreate([
                'producto_id' => $producto->id, 'almacen_id' => $almacen->id, 'sede_id' => $sedeId,
                'numero_lote' => $numeroLote ?: null, 'vence_el' => $venceEl ?: null,
            ]);
            if ($costoUnitario !== null) {
                // Si el mismo lote entra a otro precio, el costo queda promediado por cantidad.
                $previo = (float) $lote->cantidad_disponible;
                $lote->costo_unitario = $lote->costo_unitario !== null && $previo > 0
                    ? round(($previo * (float) $lote->costo_unitario + $cantidad * $costoUnitario) / ($previo + $cantidad), 4)
                    : $costoUnitario;
                $lote->save();
            }
            $this->registrar($lote, 'ingreso', $cantidad, $usuario, $motivo);

            return $lote->fresh();
        });
    }

    public function mover(Lote $lote, string $tipo, float $cantidad, Usuario $usuario, ?string $motivo = null, ?int $atencionId = null): MovimientoInventario
    {
        if (! in_array($tipo, ['salida', 'ajuste', 'merma'], true)) {
            throw ValidationException::withMessages(['tipo' => 'Movimiento no válido.']);
        }
        if (in_array($tipo, ['ajuste', 'merma'], true) && blank($motivo)) {
            throw ValidationException::withMessages(['motivo' => 'Indica el motivo del '.($tipo === 'merma' ? 'descarte' : 'ajuste').'.']);
        }
        $efecto = $tipo === 'ajuste' ? $cantidad : -$cantidad;
        if ($cantidad == 0 || ($tipo !== 'ajuste' && $cantidad < 0)) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad no es válida.']);
        }
        if ((float) $lote->cantidad_disponible + $efecto < 0) {
            throw ValidationException::withMessages(['cantidad' => 'Stock insuficiente: el lote tiene '.$this->num($lote->cantidad_disponible).'.']);
        }

        return DB::transaction(fn () => $this->registrar($lote, $tipo, $cantidad, $usuario, $motivo, $atencionId));
    }

    /**
     * Consumo de una atención: descuenta primero de los lotes que vencen antes (sin usar
     * los vencidos). No bloquea la atención si falta stock: devuelve lo que no alcanzó.
     *
     * @return array{consumido: float, faltante: float}
     */
    public function consumir(Producto $producto, int $sedeId, float $cantidad, ?int $atencionId, Usuario $usuario, ?int $almacenId = null, ?int $planItemId = null): array
    {
        $hoy = now(config('agendadent.zona_horaria'))->toDateString();

        return DB::transaction(function () use ($producto, $sedeId, $cantidad, $atencionId, $usuario, $hoy, $almacenId, $planItemId) {
            $pendiente = $cantidad;
            $lotes = Lote::where('producto_id', $producto->id)->where('sede_id', $sedeId)->where('cantidad_disponible', '>', 0)
                ->when($almacenId, fn ($q) => $q->where('almacen_id', $almacenId))
                ->where(fn ($q) => $q->whereNull('vence_el')->orWhere('vence_el', '>=', $hoy))
                ->orderByRaw('vence_el ASC NULLS LAST')->orderBy('id')->lockForUpdate()->get();
            foreach ($lotes as $lote) {
                if ($pendiente <= 0) {
                    break;
                }
                $usar = min($pendiente, (float) $lote->cantidad_disponible);
                $this->registrar($lote, 'salida', $usar, $usuario, $planItemId ? 'Insumos del procedimiento' : 'Consumo en atención', $atencionId, $planItemId);
                $pendiente = round($pendiente - $usar, 2);
            }

            return ['consumido' => round($cantidad - $pendiente, 2), 'faltante' => max(0, $pendiente)];
        });
    }

    /**
     * Pasa stock de un almacén a otro como un solo movimiento con dos extremos (§17).
     * El lote de destino conserva número, vencimiento y costo del de origen.
     */
    public function transferir(Lote $origen, Almacen $destino, float $cantidad, Usuario $usuario, ?string $motivo = null): MovimientoInventario
    {
        if ($cantidad <= 0) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad debe ser mayor que cero.']);
        }
        if ($destino->id === $origen->almacen_id) {
            throw ValidationException::withMessages(['destino' => 'Elige un almacén distinto al de origen.']);
        }
        if ((float) $origen->cantidad_disponible < $cantidad) {
            throw ValidationException::withMessages(['cantidad' => 'Stock insuficiente: el lote tiene '.$this->num($origen->cantidad_disponible).'.']);
        }

        return DB::transaction(function () use ($origen, $destino, $cantidad, $usuario, $motivo) {
            $llegada = Lote::firstOrCreate([
                'producto_id' => $origen->producto_id, 'almacen_id' => $destino->id, 'sede_id' => $destino->sede_id,
                'numero_lote' => $origen->numero_lote, 'vence_el' => $origen->vence_el?->toDateString(),
            ]);
            if ($llegada->costo_unitario === null && $origen->costo_unitario !== null) {
                $llegada->update(['costo_unitario' => $origen->costo_unitario]);
            }

            return $this->registrar($origen, 'transferencia', $cantidad, $usuario, $motivo, null, null, [
                'lote_destino_id' => $llegada->id, 'almacen_origen_id' => $origen->almacen_id, 'almacen_destino_id' => $destino->id,
            ]);
        });
    }

    private function registrar(Lote $lote, string $tipo, float $cantidad, Usuario $usuario, ?string $motivo, ?int $atencionId = null, ?int $planItemId = null, array $extremos = []): MovimientoInventario
    {
        try {
            return MovimientoInventario::create([
                'lote_id' => $lote->id, 'tipo' => $tipo, 'cantidad' => $cantidad,
                'motivo' => $motivo, 'usuario_id' => $usuario->id, 'atencion_id' => $atencionId, 'plan_item_id' => $planItemId,
            ] + $extremos);
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'lote_stock_no_negativo')) {
                throw ValidationException::withMessages(['cantidad' => 'Stock insuficiente en el lote.']);
            }
            throw $e;
        }
    }

    private function num($n): string
    {
        return rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
    }
}
