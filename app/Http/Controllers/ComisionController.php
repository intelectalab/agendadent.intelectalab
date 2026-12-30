<?php

namespace App\Http\Controllers;

use App\Domain\Catalogos\Modelos\Servicio;
use App\Domain\Cobranza\Modelos\PlanItem;
use App\Domain\Comisiones\Acciones\CalcularComisiones;
use App\Domain\Comisiones\Modelos\ComisionProfesional;
use App\Domain\Comisiones\Modelos\Liquidacion;
use App\Domain\Comisiones\Modelos\ReglaComision;
use App\Domain\Gastos\Modelos\Gasto;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Comisiones de asociados, liquidaciones y margen por profesional (modelo-datos §4 y §14). */
class ComisionController extends Controller
{
    public function __construct(private CalcularComisiones $calcular)
    {
    }

    private function hoy(): Carbon
    {
        return now(config('agendadent.zona_horaria'))->startOfDay();
    }

    public function index()
    {
        $asociados = Profesional::where('es_asociado', true)->orderBy('apellidos')->get();
        $resumen = $asociados->map(function ($p) {
            $l = $this->calcular->pendientes($p, $this->hoy());

            return ['profesional' => $p, 'pendiente' => $l->sum('pendiente'), 'tratamientos' => $l->whereNotNull('regla')->count(), 'sin_regla' => $l->whereNull('regla')->count()];
        });
        $liquidaciones = Liquidacion::with('profesional')->orderByDesc('numero')->limit(50)->get();

        return view('comisiones.index', compact('resumen', 'liquidaciones'));
    }

    public function reglas()
    {
        return view('comisiones.reglas', [
            'reglas' => ReglaComision::with('profesional', 'servicio')->orderByRaw('vigente_hasta IS NOT NULL, profesional_id IS NULL, servicio_id IS NULL')->orderByDesc('vigente_desde')->get(),
            'profesionales' => Profesional::orderBy('apellidos')->get(),
            'servicios' => Servicio::orderBy('nombre')->get(),
        ]);
    }

    public function guardarRegla(Request $request)
    {
        $datos = $request->validate([
            'profesional' => ['nullable', 'uuid'],
            'servicio' => ['nullable', 'integer'],
            'modo' => ['required', Rule::in(['porcentaje', 'monto_fijo'])],
            'valor' => ['required', 'numeric', 'min:0', Rule::when($request->input('modo') === 'porcentaje', ['max:100'])],
            'base' => ['required', Rule::in(array_keys(ReglaComision::BASES))],
            'devengue' => ['required', Rule::in(array_keys(ReglaComision::DEVENGUES))],
            'vigente_desde' => ['required', 'date'],
        ]);
        ReglaComision::create([
            'profesional_id' => ! empty($datos['profesional']) ? Profesional::where('uuid', $datos['profesional'])->value('id') : null,
            'servicio_id' => ! empty($datos['servicio']) ? Servicio::whereKey($datos['servicio'])->value('id') : null,
            'modo' => $datos['modo'], 'valor' => $datos['valor'], 'base' => $datos['base'], 'devengue' => $datos['devengue'],
            'vigente_desde' => $datos['vigente_desde'], 'creado_por_id' => $request->user()->id,
        ]);

        return back()->with('ok', 'Regla guardada. Se aplica a lo que se ejecute desde el '.Carbon::parse($datos['vigente_desde'])->format('d/m/Y').'.');
    }

    /** Las reglas no se reescriben: se termina su vigencia y se crea otra. */
    public function terminarRegla(Request $request, int $regla)
    {
        $regla = ReglaComision::findOrFail($regla);
        $hasta = $request->validate(['vigente_hasta' => ['required', 'date', 'after_or_equal:'.$regla->vigente_desde->toDateString()]])['vigente_hasta'];
        $regla->update(['vigente_hasta' => $hasta]);

        return back()->with('ok', 'Vigencia terminada.');
    }

    public function profesional(Request $request, Profesional $profesional)
    {
        $hasta = $request->filled('hasta') ? Carbon::parse($request->query('hasta'), config('agendadent.zona_horaria')) : $this->hoy();

        return view('comisiones.profesional', [
            'profesional' => $profesional,
            'hasta' => $hasta,
            'lineas' => $this->calcular->pendientes($profesional, $hasta),
            'liquidaciones' => Liquidacion::where('profesional_id', $profesional->id)->orderByDesc('numero')->get(),
        ]);
    }

    public function liquidar(Request $request, Profesional $profesional)
    {
        $datos = $request->validate(['hasta' => ['required', 'date', 'before_or_equal:'.$this->hoy()->toDateString()], 'desde' => ['required', 'date', 'before_or_equal:hasta']]);
        $hasta = Carbon::parse($datos['hasta'], config('agendadent.zona_horaria'));

        $liquidacion = DB::transaction(function () use ($profesional, $hasta, $datos, $request) {
            DB::select('SELECT pg_advisory_xact_lock(?, ?)', [7302, $request->user()->empresa_id]);
            $lineas = $this->calcular->pendientes($profesional, $hasta)->filter(fn ($l) => $l['regla']);
            abort_if($lineas->isEmpty(), 409, 'No hay nada por liquidar hasta esa fecha.');
            $liq = Liquidacion::create([
                'profesional_id' => $profesional->id, 'numero' => (int) Liquidacion::max('numero') + 1,
                'periodo_inicio' => $datos['desde'], 'periodo_fin' => $hasta->toDateString(),
                'monto_total' => round($lineas->sum('pendiente'), 2), 'creado_por_id' => $request->user()->id,
            ]);
            foreach ($lineas as $l) {
                ComisionProfesional::create([
                    'profesional_id' => $profesional->id, 'plan_item_id' => $l['item']->id, 'regla_id' => $l['regla']->id, 'liquidacion_id' => $liq->id,
                    'modo' => $l['regla']->modo, 'valor_configurado' => $l['regla']->valor, 'base' => $l['regla']->base, 'devengue' => $l['regla']->devengue,
                    'monto_bruto' => $l['bruto'], 'costo_laboratorio' => $l['laboratorio'], 'costo_insumos' => $l['insumos'],
                    'fraccion_cobrada' => $l['fraccion'], 'monto_devengado' => $l['pendiente'],
                ]);
            }

            return $liq;
        });

        return redirect()->route('comisiones.liquidacion', $liquidacion)->with('ok', 'Liquidación N.º '.$liquidacion->numero.' emitida.');
    }

    public function liquidacion(Liquidacion $liquidacion)
    {
        $this->autorizarVer($liquidacion);
        $liquidacion->load('profesional', 'creadoPor', 'lineas.planItem.servicio', 'lineas.planItem.plan.historiaClinica.paciente', 'lineas.regla');

        return view('comisiones.liquidacion', compact('liquidacion'));
    }

    private function autorizarVer(Liquidacion $liquidacion): void
    {
        $u = auth()->user();
        abort_unless($u->tienePermiso('ver_comisiones') || $u->profesional()?->id === $liquidacion->profesional_id, 403);
    }

    public function pagar(Request $request, Liquidacion $liquidacion)
    {
        abort_unless($liquidacion->estado === 'emitida', 409, 'Esta liquidación ya no está por pagar.');
        $datos = $request->validate(['forma_pago' => ['required', Rule::in(array_keys(Gasto::FORMAS_PAGO))]]);
        $liquidacion->update(['estado' => 'pagada', 'pagada_en' => now(), 'forma_pago' => $datos['forma_pago']]);

        return back()->with('ok', 'Liquidación marcada como pagada.');
    }

    public function anular(Request $request, Liquidacion $liquidacion)
    {
        abort_unless($liquidacion->estado === 'emitida', 409, 'Solo se anula una liquidación que aún no se pagó.');
        $datos = $request->validate(['motivo' => ['required', 'max:1000']], ['motivo.required' => 'Escribe por qué se anula.']);
        $liquidacion->update(['estado' => 'anulada', 'motivo_anulacion' => $datos['motivo']]);

        return redirect()->route('comisiones.profesional', $liquidacion->profesional)->with('ok', 'Liquidación anulada. Sus tratamientos vuelven a quedar por liquidar.');
    }

    /** Lo que deja cada profesional en el mes: producción menos laboratorio, insumos y comisión. */
    public function margen(Request $request)
    {
        $zona = config('agendadent.zona_horaria');
        $mes = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('mes')) ? Carbon::createFromFormat('Y-m-d', $request->query('mes').'-01', $zona)->startOfDay() : now($zona)->startOfMonth();
        $items = PlanItem::with('servicio', 'plan', 'ejecutadoPor')->where('estado', 'ejecutado')
            ->whereBetween('ejecutado_en', [$mes->copy()->utc(), $mes->copy()->endOfMonth()->utc()])->get();

        $filas = $items->map(function (PlanItem $i) {
            $lab = $this->calcular->costoLaboratorio($i);
            $insumos = $this->calcular->costoInsumos($i);
            $comision = 0.0;
            if ($i->ejecutadoPor?->es_asociado) {
                $linea = $this->calcular->linea($i, $i->ejecutado_por_id, $this->hoy());
                $comision = $linea['total'] ?? 0.0;
            }

            return ['item' => $i, 'produccion' => $i->subtotal(), 'laboratorio' => $lab, 'insumos' => $insumos, 'comision' => $comision];
        });
        $agrupar = fn ($clave, $nombre) => $filas->groupBy($clave)->map(function ($g) use ($nombre) {
            $r = ['nombre' => $nombre($g->first()['item']), 'cantidad' => $g->count()];
            foreach (['produccion', 'laboratorio', 'insumos', 'comision'] as $k) {
                $r[$k] = round($g->sum($k), 2);
            }
            $r['margen'] = round($r['produccion'] - $r['laboratorio'] - $r['insumos'] - $r['comision'], 2);
            $r['porcentaje'] = $r['produccion'] > 0 ? round(100 * $r['margen'] / $r['produccion'], 1) : 0;

            return $r;
        })->sortByDesc('produccion')->values();

        return view('comisiones.margen', [
            'mes' => $mes,
            'porProfesional' => $agrupar(fn ($f) => $f['item']->ejecutado_por_id, fn ($i) => $i->ejecutadoPor?->nombreCompleto() ?? '—'),
            'porServicio' => $agrupar(fn ($f) => $f['item']->procedimiento_id, fn ($i) => $i->servicio->nombre),
        ]);
    }

    /** El asociado ve lo suyo: lo pendiente y sus liquidaciones. */
    public function mias(Request $request)
    {
        $profesional = $request->user()->profesional();
        abort_unless($profesional?->es_asociado, 403);

        return view('comisiones.profesional', [
            'profesional' => $profesional, 'hasta' => $this->hoy(), 'soloLectura' => true,
            'lineas' => $this->calcular->pendientes($profesional, $this->hoy()),
            'liquidaciones' => Liquidacion::where('profesional_id', $profesional->id)->where('estado', '<>', 'anulada')->orderByDesc('numero')->get(),
        ]);
    }
}
