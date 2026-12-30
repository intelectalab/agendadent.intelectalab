<?php

namespace App\Http\Controllers;

use App\Domain\Caja\Modelos\SesionCaja;
use App\Domain\Gastos\Acciones\RegistrarGasto;
use App\Domain\Gastos\Modelos\CategoriaGasto;
use App\Domain\Gastos\Modelos\Gasto;
use App\Support\SedeActiva;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class GastoController extends Controller
{
    public function index(Request $request)
    {
        CategoriaGasto::asegurarSemilla();
        $zona = config('agendadent.zona_horaria');
        $mes = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('mes')) ? Carbon::createFromFormat('Y-m-d', $request->query('mes').'-01', $zona) : now($zona)->startOfMonth();
        $mes = $mes->startOfMonth();
        $anterior = $mes->copy()->subMonth();
        $categoriaId = $request->integer('categoria') ?: null;

        $delMes = fn (Carbon $m) => Gasto::whereBetween('emitido_el', [$m->toDateString(), $m->copy()->endOfMonth()->toDateString()]);

        $gastos = $delMes($mes)->with('categoria', 'usuario', 'sesionCaja')
            ->when($categoriaId, fn ($q) => $q->where('categoria_id', $categoriaId))
            ->orderByDesc('emitido_el')->orderByDesc('id')->get();

        $porCategoria = fn (Carbon $m) => $delMes($m)->where('estado', '!=', 'anulado')->selectRaw('categoria_id, SUM(total) AS total')->groupBy('categoria_id')->pluck('total', 'categoria_id');
        $actual = $porCategoria($mes);
        $previo = $porCategoria($anterior);
        $categorias = CategoriaGasto::orderBy('nombre')->get();
        $resumen = $categorias->map(fn ($c) => [
            'categoria' => $c,
            'total' => (float) ($actual[$c->id] ?? 0),
            'anterior' => (float) ($previo[$c->id] ?? 0),
        ])->filter(fn ($r) => $r['total'] > 0 || $r['anterior'] > 0)->sortByDesc('total')->values();

        $vigentes = $gastos->where('estado', '!=', 'anulado');
        $totales = [
            'mes' => (float) $actual->sum(),
            'anterior' => (float) $previo->sum(),
            'pagado' => (float) $vigentes->where('estado', 'pagado')->sum('total'),
            'por_pagar' => (float) $vigentes->where('estado', 'registrado')->sum('total'),
        ];

        return view('gastos.index', compact('gastos', 'resumen', 'totales', 'mes', 'anterior', 'categorias', 'categoriaId'));
    }

    public function create()
    {
        CategoriaGasto::asegurarSemilla();
        $sede = SedeActiva::obtener();

        return view('gastos.form', [
            'categorias' => CategoriaGasto::where('activo', true)->orderBy('nombre')->get(),
            'caja' => SesionCaja::abiertaEnSede($sede?->id),
            'sede' => $sede,
        ]);
    }

    public function store(Request $request, RegistrarGasto $registrar)
    {
        $datos = $request->validate([
            'categoria_id' => ['required', Rule::exists('categoria_gasto', 'id')->where('empresa_id', $request->user()->empresa_id)],
            'proveedor_ruc' => ['nullable', 'digits:11'],
            'proveedor_nombre' => ['required', 'max:150'],
            'descripcion' => ['nullable', 'max:255'],
            'tipo_comprobante' => ['required', Rule::in(array_keys(Gasto::COMPROBANTES))],
            'serie' => ['nullable', 'max:20'],
            'numero' => ['nullable', 'max:20'],
            'emitido_el' => ['required', 'date', 'before_or_equal:today'],
            'subtotal' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'igv' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'forma_pago' => ['required', Rule::in(array_keys(Gasto::FORMAS_PAGO))],
            'pagado' => ['nullable', 'boolean'],
            'desde_caja' => ['nullable', 'boolean'],
            'documento' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:8192'],
        ], [
            'required' => 'Este campo es obligatorio.',
            'proveedor_ruc.digits' => 'El RUC tiene 11 dígitos.',
            'emitido_el.before_or_equal' => 'La fecha no puede ser futura.',
            'documento.mimes' => 'Adjunta un PDF, JPG o PNG.',
        ]);
        if ((float) $datos['subtotal'] + (float) ($datos['igv'] ?? 0) <= 0) {
            return back()->withErrors(['subtotal' => 'El total debe ser mayor que cero.'])->withInput();
        }

        $sede = SedeActiva::obtener();
        abort_unless($sede, 409, 'La clínica no tiene sedes.');
        $gasto = $registrar->ejecutar($datos, $sede->id, $request->user(), $request->file('documento'));

        $mensaje = 'Gasto de '.soles($gasto->total).' registrado'.($gasto->sesion_caja_id ? ' y descontado del efectivo de la caja.' : '.');
        $destino = $request->user()->tienePermiso('ver_gastos') ? route('gastos.index', ['mes' => $gasto->emitido_el->format('Y-m')]) : route('caja.index');

        return redirect($destino)->with('exito', $mensaje);
    }

    public function pagar(Request $request, Gasto $gasto, RegistrarGasto $registrar)
    {
        $registrar->pagar($gasto, now(config('agendadent.zona_horaria'))->toDateString());

        return back()->with('exito', 'Gasto marcado como pagado.');
    }

    public function anular(Request $request, Gasto $gasto, RegistrarGasto $registrar)
    {
        $datos = $request->validate(['motivo' => ['required', 'max:500']], ['motivo.required' => 'Escribe el motivo de la anulación.']);
        $registrar->anular($gasto, $datos['motivo']);

        return back()->with('exito', 'Gasto anulado. Se conserva en el historial.');
    }

    public function documento(Gasto $gasto)
    {
        abort_unless($gasto->documento_ruta && Storage::disk('local')->exists($gasto->documento_ruta), 404);

        return Storage::disk('local')->response($gasto->documento_ruta);
    }
}
