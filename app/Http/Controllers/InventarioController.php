<?php

namespace App\Http\Controllers;

use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\Inventario\Acciones\MoverInventario;
use App\Domain\Inventario\Modelos\Almacen;
use App\Domain\Inventario\Modelos\Lote;
use App\Domain\Inventario\Modelos\StockMinimoAlmacen;
use App\Domain\Inventario\Modelos\MovimientoInventario;
use App\Domain\Inventario\Modelos\Producto;
use App\Support\SedeActiva;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class InventarioController extends Controller
{
    /** Productos con su stock en la sede y los avisos de mínimo y vencimiento. */
    public static function resumen(?int $sedeId, ?int $almacenId = null)
    {
        $hoy = now(config('agendadent.zona_horaria'))->startOfDay();
        $limite = $hoy->copy()->addDays(config('agendadent.inventario.dias_alerta_vencimiento'));
        $minimos = $almacenId ? StockMinimoAlmacen::where('almacen_id', $almacenId)->pluck('minimo', 'producto_id') : collect();
        $donde = fn ($q) => $q->where('sede_id', $sedeId)->when($almacenId, fn ($w) => $w->where('almacen_id', $almacenId));

        return Producto::where('activo', true)
            ->withSum(['lotes as stock' => fn ($q) => $donde($q)->where(fn ($w) => $w->whereNull('vence_el')->orWhere('vence_el', '>=', $hoy->toDateString()))], 'cantidad_disponible')
            ->withSum(['lotes as vencido' => fn ($q) => $donde($q)->where('vence_el', '<', $hoy->toDateString())], 'cantidad_disponible')
            ->withMin(['lotes as proximo_vencimiento' => fn ($q) => $donde($q)->where('cantidad_disponible', '>', 0)->where('vence_el', '>=', $hoy->toDateString())], 'vence_el')
            ->orderBy('nombre')->get()
            ->each(function ($p) use ($limite, $minimos, $almacenId) {
                // En un almacén concreto manda su propio mínimo; sin él, el mínimo general es de la sede.
                if ($almacenId) {
                    $p->stock_minimo = $minimos[$p->id] ?? 0;
                }
                $p->stock = (float) ($p->stock ?? 0);
                $p->vencido = (float) ($p->vencido ?? 0);
                $p->bajo_minimo = $p->stock_minimo > 0 && $p->stock < (float) $p->stock_minimo;
                $p->por_vencer = $p->proximo_vencimiento && Carbon::parse($p->proximo_vencimiento)->lte($limite);
            });
    }

    public function index(Request $request)
    {
        $sede = SedeActiva::obtener();
        $almacenes = $sede ? Almacen::where('sede_id', $sede->id)->where('activo', true)->orderByRaw("tipo <> 'central'")->orderBy('nombre')->get() : collect();
        $almacen = $almacenes->firstWhere('uuid', $request->query('almacen'));
        $productos = self::resumen($sede?->id, $almacen?->id);
        $filtro = $request->query('ver');
        $buscar = trim((string) $request->query('buscar'));
        $lista = $productos
            ->when($filtro === 'alertas', fn ($c) => $c->filter(fn ($p) => $p->bajo_minimo || $p->por_vencer || $p->vencido > 0))
            ->when($buscar !== '', fn ($c) => $c->filter(fn ($p) => str_contains(mb_strtolower($p->nombre.' '.$p->codigo), mb_strtolower($buscar))));

        return view('inventario.index', compact('productos', 'lista', 'sede', 'filtro', 'buscar', 'almacenes', 'almacen'));
    }

    public function create()
    {
        return view('inventario.producto-form', ['producto' => new Producto(['unidad_medida' => 'unidad', 'stock_minimo' => 0])]);
    }

    public function store(Request $request)
    {
        $producto = Producto::create($this->validarProducto($request));

        return redirect()->route('inventario.show', $producto)->with('exito', 'Producto creado. Registra el primer ingreso para tener stock.');
    }

    public function edit(Producto $producto)
    {
        return view('inventario.producto-form', compact('producto'));
    }

    public function update(Request $request, Producto $producto)
    {
        $producto->update($this->validarProducto($request, $producto));

        return redirect()->route('inventario.show', $producto)->with('exito', 'Producto actualizado.');
    }

    public function show(Producto $producto)
    {
        $sede = SedeActiva::obtener();
        $lotes = Lote::with('almacen')->where('producto_id', $producto->id)->where('sede_id', $sede?->id)
            ->orderByRaw('cantidad_disponible = 0')->orderBy('almacen_id')->orderByRaw('vence_el ASC NULLS LAST')->get();
        $movimientos = MovimientoInventario::with('lote', 'usuario', 'almacenOrigen', 'almacenDestino')
            ->where(fn ($q) => $q->whereIn('lote_id', $lotes->pluck('id'))->orWhereIn('lote_destino_id', $lotes->pluck('id')))
            ->orderByDesc('id')->limit(50)->get();
        $resumen = self::resumen($sede?->id)->firstWhere('id', $producto->id);
        $almacenes = Almacen::where('sede_id', $sede?->id)->where('activo', true)->orderByRaw("tipo <> 'central'")->orderBy('nombre')->get();
        $minimos = StockMinimoAlmacen::where('producto_id', $producto->id)->pluck('minimo', 'almacen_id');

        return view('inventario.show', compact('producto', 'lotes', 'movimientos', 'sede', 'resumen', 'almacenes', 'minimos'));
    }

    public function ingreso(Request $request, Producto $producto, MoverInventario $mover)
    {
        $datos = $request->validate([
            'numero_lote' => ['nullable', 'max:40'],
            'vence_el' => ['nullable', 'date'],
            'cantidad' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'motivo' => ['nullable', 'max:255'],
            'costo_unitario' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'almacen' => ['nullable', 'uuid'],
        ], ['cantidad.required' => 'Indica la cantidad.', 'cantidad.gt' => 'La cantidad debe ser mayor que cero.']);
        $almacenId = filled($datos['almacen'] ?? null) ? Almacen::where('uuid', $datos['almacen'])->where('sede_id', SedeActiva::obtener()->id)->firstOrFail()->id : null;
        $mover->ingresar($producto, SedeActiva::obtener()->id, $datos['numero_lote'] ?? null, $datos['vence_el'] ?? null, (float) $datos['cantidad'], $request->user(), $datos['motivo'] ?? null, isset($datos['costo_unitario']) ? (float) $datos['costo_unitario'] : null, $almacenId);

        return back()->with('exito', 'Ingreso registrado.');
    }

    public function movimiento(Request $request, Lote $lote, MoverInventario $mover)
    {
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(['salida', 'ajuste', 'merma'])],
            'cantidad' => ['required', 'numeric', 'not_in:0', 'min:-999999', 'max:999999'],
            'motivo' => ['nullable', 'max:255'],
        ], ['cantidad.required' => 'Indica la cantidad.', 'cantidad.not_in' => 'La cantidad no puede ser cero.']);
        abort_unless($lote->sede_id === SedeActiva::obtener()?->id, 404);
        $mover->mover($lote, $datos['tipo'], (float) $datos['cantidad'], $request->user(), $datos['motivo'] ?? null);

        return back()->with('exito', MovimientoInventario::TIPOS[$datos['tipo']].' registrada.');
    }

    /** Pasa stock de un almacén a otro de la misma sede: un solo movimiento con dos extremos. */
    public function transferir(Request $request, Lote $lote, MoverInventario $mover)
    {
        abort_unless($lote->sede_id === SedeActiva::obtener()?->id, 404);
        $datos = $request->validate([
            'destino' => ['required', 'uuid'],
            'cantidad' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'motivo' => ['nullable', 'max:255'],
        ], ['destino.required' => 'Elige a qué almacén va.', 'cantidad.gt' => 'La cantidad debe ser mayor que cero.']);
        $destino = Almacen::where('uuid', $datos['destino'])->where('sede_id', $lote->sede_id)->where('activo', true)->firstOrFail();
        $mover->transferir($lote, $destino, (float) $datos['cantidad'], $request->user(), $datos['motivo'] ?? null);

        return back()->with('exito', 'Transferencia registrada hacia '.$destino->nombre.'.');
    }

    public function minimo(Request $request, Producto $producto)
    {
        $datos = $request->validate(['minimos' => ['array'], 'minimos.*' => ['nullable', 'numeric', 'min:0', 'max:999999']]);
        $almacenes = Almacen::where('sede_id', SedeActiva::obtener()?->id)->pluck('id', 'uuid');
        foreach ($datos['minimos'] ?? [] as $uuid => $minimo) {
            if (! isset($almacenes[$uuid])) {
                continue;
            }
            filled($minimo)
                ? StockMinimoAlmacen::updateOrCreate(['producto_id' => $producto->id, 'almacen_id' => $almacenes[$uuid]], ['minimo' => $minimo])
                : StockMinimoAlmacen::where('producto_id', $producto->id)->where('almacen_id', $almacenes[$uuid])->delete();
        }

        return back()->with('exito', 'Mínimos por almacén guardados.');
    }

    public function almacenes()
    {
        $sede = SedeActiva::obtener();
        Almacen::centralDe($sede->id);

        return view('inventario.almacenes', [
            'sede' => $sede,
            'almacenes' => Almacen::with('responsable')->where('sede_id', $sede->id)->withCount(['lotes as lotes_con_stock' => fn ($q) => $q->where('cantidad_disponible', '>', 0)])
                ->orderByRaw("tipo <> 'central'")->orderBy('nombre')->get(),
            'sillones' => \App\Domain\Agenda\Modelos\Sillon::where('sede_id', $sede->id)->orderBy('nombre')->get(),
            'usuarios' => \App\Domain\Acceso\Modelos\Usuario::where('activo', true)->orderBy('nombre')->get(),
        ]);
    }

    public function guardarAlmacen(Request $request)
    {
        $sede = SedeActiva::obtener();
        $datos = $request->validate([
            'nombre' => ['required', 'max:80', Rule::unique('almacen', 'nombre')->where('sede_id', $sede->id)],
            'tipo' => ['required', Rule::in(['gabinete', 'esterilizacion', 'laboratorio'])],
            'responsable' => ['nullable', 'integer'],
        ], ['required' => 'Este campo es obligatorio.', 'nombre.unique' => 'Ya hay un almacén con ese nombre en la sede.']);
        Almacen::create([
            'sede_id' => $sede->id, 'nombre' => $datos['nombre'], 'tipo' => $datos['tipo'], 'activo' => true,
            'responsable_id' => filled($datos['responsable'] ?? null) ? \App\Domain\Acceso\Modelos\Usuario::whereKey($datos['responsable'])->value('id') : null,
        ]);

        return back()->with('exito', 'Almacén creado.');
    }

    public function sillones(Request $request)
    {
        $sede = SedeActiva::obtener();
        $almacenes = Almacen::where('sede_id', $sede->id)->pluck('id', 'uuid');
        foreach ((array) $request->input('sillones', []) as $sillonId => $uuid) {
            \App\Domain\Agenda\Modelos\Sillon::where('sede_id', $sede->id)->whereKey((int) $sillonId)
                ->update(['almacen_id' => filled($uuid) ? ($almacenes[$uuid] ?? null) : null]);
        }

        return back()->with('exito', 'Gabinetes actualizados: los insumos de cada sillón se descuentan de su almacén.');
    }

    /** Insumos usados en una atención (no bloquea la atención si falta stock). */
    public function consumo(Request $request, Atencion $atencion, MoverInventario $mover)
    {
        abort_unless($request->user()->profesional()?->id === $atencion->profesional_id, 403, 'Solo el profesional de la atención registra sus insumos.');
        $datos = $request->validate([
            'producto' => ['required', 'uuid'],
            'cantidad' => ['required', 'numeric', 'gt:0', 'max:9999'],
        ], ['producto.required' => 'Elige el insumo.', 'cantidad.gt' => 'La cantidad debe ser mayor que cero.']);
        $producto = Producto::where('uuid', $datos['producto'])->where('activo', true)->firstOrFail();
        $r = $mover->consumir($producto, $atencion->sede_id, (float) $datos['cantidad'], $atencion->id, $request->user());

        $msg = $r['faltante'] > 0
            ? "Se descontó {$r['consumido']} de {$producto->nombre}. Faltaron {$r['faltante']} en stock: avisa para reponer."
            : "Se descontó {$r['consumido']} de {$producto->nombre} del inventario.";

        return back()->with('exito', $msg);
    }

    private function validarProducto(Request $request, ?Producto $producto = null): array
    {
        $datos = $request->validate([
            'nombre' => ['required', 'max:150', Rule::unique('producto', 'nombre')->where('empresa_id', $request->user()->empresa_id)->ignore($producto?->id)],
            'codigo' => ['nullable', 'max:30'],
            'unidad_medida' => ['required', Rule::in(array_keys(Producto::UNIDADES))],
            'stock_minimo' => ['required', 'numeric', 'min:0', 'max:999999'],
            'digemid_codigo' => ['nullable', 'max:30'],
            'controlado' => ['nullable', 'boolean'],
            'requiere_receta' => ['nullable', 'boolean'],
            'activo' => ['nullable', 'boolean'],
        ], ['nombre.required' => 'Escribe el nombre.', 'nombre.unique' => 'Ya existe un producto con ese nombre.']);

        return $datos + ['controlado' => false, 'requiere_receta' => false, 'activo' => $producto ? false : true];
    }
}
