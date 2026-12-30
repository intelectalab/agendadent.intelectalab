<?php

namespace App\Http\Controllers;

use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Catalogos\Modelos\Servicio;
use App\Domain\Cobranza\Modelos\PlanTratamiento;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\Inventario\Acciones\MoverInventario;
use App\Domain\Inventario\Modelos\Almacen;
use App\Domain\Inventario\Modelos\Producto;
use App\Domain\Inventario\Modelos\ServicioInsumo;
use App\Support\SedeActiva;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Insumos por procedimiento (§24): la receta de cada servicio y su descuento al marcar
 * un tratamiento como hecho, desde el almacén del gabinete y con cantidades ajustables.
 */
class InsumoProcedimientoController extends Controller
{
    public function receta(Servicio $servicio)
    {
        return view('servicios.insumos', [
            'servicio' => $servicio,
            'receta' => ServicioInsumo::with('producto')->where('servicio_id', $servicio->id)->get(),
            'productos' => Producto::where('activo', true)->orderBy('nombre')->get(),
        ]);
    }

    public function agregar(Request $request, Servicio $servicio)
    {
        $datos = $request->validate([
            'producto' => ['required', 'uuid'],
            'cantidad' => ['required', 'numeric', 'gt:0', 'max:9999'],
            'obligatorio' => ['nullable', 'boolean'],
        ], ['producto.required' => 'Elige el insumo.', 'cantidad.gt' => 'La cantidad debe ser mayor que cero.']);
        $producto = Producto::where('uuid', $datos['producto'])->firstOrFail();
        ServicioInsumo::updateOrCreate(['servicio_id' => $servicio->id, 'producto_id' => $producto->id], [
            'cantidad' => $datos['cantidad'], 'obligatorio' => $request->boolean('obligatorio'),
        ]);

        return back()->with('exito', $producto->nombre.' agregado a la receta.');
    }

    public function quitar(Servicio $servicio, ServicioInsumo $insumo)
    {
        abort_unless($insumo->servicio_id === $servicio->id, 404);
        $insumo->delete();

        return back()->with('exito', 'Insumo quitado de la receta.');
    }

    public function confirmar(PlanTratamiento $plan, int $item)
    {
        $item = $plan->items()->with('servicio', 'atencion')->whereKey($item)->firstOrFail();
        abort_unless($item->estado === 'ejecutado', 409, 'Primero marca el tratamiento como hecho.');
        $sedeId = $item->atencion?->sede_id ?? SedeActiva::obtener()?->id;
        $receta = ServicioInsumo::with('producto')->where('servicio_id', $item->procedimiento_id)->get();

        return view('planes.insumos', [
            'plan' => $plan, 'item' => $item, 'receta' => $receta,
            'almacenes' => Almacen::where('sede_id', $sedeId)->where('activo', true)->orderByRaw("tipo <> 'central'")->orderBy('nombre')->get(),
            'sugerido' => $this->almacenDelGabinete($item->atencion, $sedeId),
            'stock' => \App\Domain\Inventario\Modelos\Lote::where('sede_id', $sedeId)->whereIn('producto_id', $receta->pluck('producto_id'))
                ->where('cantidad_disponible', '>', 0)->selectRaw('producto_id, almacen_id, sum(cantidad_disponible) as total')->groupBy('producto_id', 'almacen_id')->get()
                ->groupBy('producto_id')->map(fn ($g) => $g->pluck('total', 'almacen_id')),
        ]);
    }

    public function registrar(Request $request, PlanTratamiento $plan, int $item, MoverInventario $mover)
    {
        $item = $plan->items()->with('atencion')->whereKey($item)->firstOrFail();
        abort_unless($item->estado === 'ejecutado', 409);
        if ($item->insumos_registrados_en) {
            throw ValidationException::withMessages(['cantidades' => 'Los insumos de este tratamiento ya se descontaron.']);
        }
        $datos = $request->validate([
            'almacen' => ['required', 'uuid'],
            'cantidades' => ['array'],
            'cantidades.*' => ['nullable', 'numeric', 'min:0', 'max:9999'],
        ]);
        $sedeId = $item->atencion?->sede_id ?? SedeActiva::obtener()->id;
        $almacen = Almacen::where('uuid', $datos['almacen'])->where('sede_id', $sedeId)->firstOrFail();
        $receta = ServicioInsumo::with('producto')->where('servicio_id', $item->procedimiento_id)->get()->keyBy(fn ($r) => $r->producto->uuid);

        $faltantes = [];
        DB::transaction(function () use ($datos, $receta, $mover, $sedeId, $almacen, $item, $request, &$faltantes) {
            foreach ($receta as $uuid => $fila) {
                $cantidad = (float) ($datos['cantidades'][$uuid] ?? 0);
                if ($cantidad <= 0) {
                    if ($fila->obligatorio) {
                        throw ValidationException::withMessages(["cantidades.$uuid" => "{$fila->producto->nombre} es obligatorio en este procedimiento."]);
                    }

                    continue;
                }
                $r = $mover->consumir($fila->producto, $sedeId, $cantidad, $item->atencion_id, $request->user(), $almacen->id, $item->id);
                if ($r['faltante'] > 0) {
                    $faltantes[] = "{$fila->producto->nombre} (faltaron {$r['faltante']})";
                }
            }
            $item->update(['insumos_registrados_en' => now()]);
        });

        $msg = 'Insumos descontados de '.$almacen->nombre.'.';
        if ($faltantes) {
            $msg .= ' No alcanzó el stock de: '.implode(', ', $faltantes).'. Avisa para reponer.';
        }

        return redirect()->route('planes.show', $plan)->with('exito', $msg);
    }

    /** El almacén del sillón donde se atendió; si el sillón no tiene uno, el central. */
    private function almacenDelGabinete(?Atencion $atencion, ?int $sedeId): ?int
    {
        $sillon = $atencion?->cita_id ? Cita::with('sillon')->find($atencion->cita_id)?->sillon : null;

        return $sillon?->almacen_id ?? ($sedeId ? Almacen::centralDe($sedeId)->id : null);
    }
}
