<?php

namespace App\Http\Controllers;

use App\Domain\Cobranza\Modelos\PlanItem;
use App\Domain\Gastos\Acciones\RegistrarGasto;
use App\Domain\Gastos\Modelos\CategoriaGasto;
use App\Domain\Laboratorio\Modelos\Laboratorio;
use App\Domain\Laboratorio\Modelos\OrdenLaboratorio;
use App\Domain\Laboratorio\Modelos\OrdenLaboratorioEvento;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\SedeActiva;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Órdenes de laboratorio dental (docs/modelo-datos.md §13). */
class LaboratorioController extends Controller
{
    public function index(Request $request)
    {
        $ver = in_array($request->query('ver'), ['abiertas', 'atrasadas', 'por_instalar', 'todas'], true) ? $request->query('ver') : 'abiertas';
        $hoy = now(config('agendadent.zona_horaria'))->toDateString();

        $ordenes = OrdenLaboratorio::with('laboratorio', 'paciente')
            ->when($ver === 'abiertas', fn ($q) => $q->whereIn('estado', ['borrador', 'enviada', 'en_proceso', 'recibida', 'probada']))
            ->when($ver === 'atrasadas', fn ($q) => $q->whereIn('estado', ['enviada', 'en_proceso'])->where('prometido_para_el', '<', $hoy))
            ->when($ver === 'por_instalar', fn ($q) => $q->whereIn('estado', ['recibida', 'probada']))
            ->when($request->filled('laboratorio'), fn ($q) => $q->whereHas('laboratorio', fn ($l) => $l->where('uuid', $request->query('laboratorio'))))
            ->orderByDesc('id')->limit(200)->get();

        $laboratorios = Laboratorio::orderBy('razon_social')->get();
        $indicadores = $this->indicadores($laboratorios);

        $conteo = [
            'abiertas' => OrdenLaboratorio::whereIn('estado', ['borrador', 'enviada', 'en_proceso', 'recibida', 'probada'])->count(),
            'atrasadas' => OrdenLaboratorio::whereIn('estado', ['enviada', 'en_proceso'])->where('prometido_para_el', '<', $hoy)->count(),
            'por_instalar' => OrdenLaboratorio::whereIn('estado', ['recibida', 'probada'])->count(),
        ];

        return view('laboratorio.index', compact('ordenes', 'laboratorios', 'indicadores', 'ver', 'conteo'));
    }

    /** Reprocesos, atrasos y costo por laboratorio: se calculan de las órdenes, no se guardan. */
    private function indicadores($laboratorios)
    {
        $filas = OrdenLaboratorio::selectRaw("laboratorio_id,
                COUNT(*) FILTER (WHERE estado <> 'anulada') AS ordenes,
                COUNT(*) FILTER (WHERE reenvio_de_id IS NOT NULL) AS reprocesos,
                COUNT(*) FILTER (WHERE recibido_el IS NOT NULL AND prometido_para_el IS NOT NULL AND recibido_el > prometido_para_el) AS atrasos,
                COUNT(*) FILTER (WHERE recibido_el IS NOT NULL AND prometido_para_el IS NOT NULL) AS con_plazo,
                COALESCE(SUM(costo) FILTER (WHERE estado <> 'anulada'), 0) AS costo,
                COALESCE(SUM(costo) FILTER (WHERE estado <> 'anulada' AND gasto_id IS NULL AND recibido_el IS NOT NULL), 0) AS por_liquidar,
                AVG(recibido_el - enviado_el) FILTER (WHERE recibido_el IS NOT NULL AND enviado_el IS NOT NULL) AS dias")
            ->groupBy('laboratorio_id')->get()->keyBy('laboratorio_id');

        return $laboratorios->map(function ($l) use ($filas) {
            $f = $filas[$l->id] ?? null;
            $ordenes = (int) ($f->ordenes ?? 0);

            return [
                'laboratorio' => $l,
                'ordenes' => $ordenes,
                'reprocesos' => $ordenes ? round(100 * $f->reprocesos / $ordenes, 1) : 0,
                'atrasos' => ($f->con_plazo ?? 0) ? round(100 * $f->atrasos / $f->con_plazo, 1) : 0,
                'costo' => (float) ($f->costo ?? 0),
                'por_liquidar' => (float) ($f->por_liquidar ?? 0),
                'dias' => $f?->dias !== null ? round((float) $f->dias, 1) : null,
            ];
        });
    }

    public function guardarLaboratorio(Request $request)
    {
        $datos = $request->validate([
            'razon_social' => ['required', 'max:255'],
            'ruc' => ['nullable', 'digits:11'],
            'contacto' => ['nullable', 'max:120'],
            'telefono' => ['nullable', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'dias_entrega_promedio' => ['required', 'integer', 'min:1', 'max:90'],
        ]);
        Laboratorio::create($datos);

        return back()->with('ok', 'Laboratorio registrado.');
    }

    public function create(Request $request)
    {
        $paciente = $request->filled('paciente') ? Paciente::where('uuid', $request->query('paciente'))->first() : null;

        return view('laboratorio.form', [
            'paciente' => $paciente,
            'pacientes' => $paciente ? collect() : Paciente::orderBy('apellido_paterno')->limit(500)->get(),
            'laboratorios' => Laboratorio::where('activo', true)->orderBy('razon_social')->get(),
            'items' => $paciente ? $this->itemsDelPlan($paciente) : collect(),
        ]);
    }

    private function itemsDelPlan(Paciente $paciente)
    {
        return PlanItem::with('servicio', 'plan')
            ->whereHas('plan', fn ($q) => $q->whereIn('estado', ['aceptado_total', 'aceptado_parcial'])
                ->whereHas('historiaClinica', fn ($h) => $h->where('paciente_id', $paciente->id)))
            ->get();
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'paciente' => ['required', 'uuid'],
            'laboratorio' => ['required', 'uuid'],
            'tipo_trabajo' => ['required', Rule::in(array_keys(OrdenLaboratorio::TIPOS))],
            'piezas_fdi' => ['nullable', 'max:60', 'regex:/^[1-8][1-8](\s*,\s*[1-8][1-8])*$/'],
            'especificaciones' => ['required', 'max:4000'],
            'color_vita' => ['nullable', 'max:10'],
            'prometido_para_el' => ['nullable', 'date'],
            'costo' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'plan_item' => ['nullable', 'integer'],
            'enviar' => ['nullable', 'boolean'],
        ], ['piezas_fdi.regex' => 'Escribe las piezas en notación FDI separadas por comas, por ejemplo 11, 21.']);

        $paciente = Paciente::where('uuid', $datos['paciente'])->firstOrFail();
        $lab = Laboratorio::where('uuid', $datos['laboratorio'])->firstOrFail();
        $item = ! empty($datos['plan_item']) ? $this->itemsDelPlan($paciente)->firstWhere('id', (int) $datos['plan_item']) : null;
        $sede = SedeActiva::obtener() ?? abort(409, 'Elige una sede.');

        $orden = DB::transaction(function () use ($datos, $paciente, $lab, $item, $sede, $request) {
            $orden = OrdenLaboratorio::create([
                'sede_id' => $sede->id,
                'laboratorio_id' => $lab->id,
                'paciente_id' => $paciente->id,
                'plan_item_id' => $item?->id,
                'numero' => $this->siguienteNumero(),
                'tipo_trabajo' => $datos['tipo_trabajo'],
                'piezas_fdi' => $datos['piezas_fdi'] ?? null,
                'especificaciones' => $datos['especificaciones'],
                'color_vita' => $datos['color_vita'] ?? null,
                'prometido_para_el' => $datos['prometido_para_el'] ?? null,
                'costo' => $datos['costo'] ?? null,
                'creado_por_id' => $request->user()->id,
            ]);
            $this->evento($orden, null, 'borrador', $request);
            if ($request->boolean('enviar')) {
                $this->cambiar($orden, 'enviada', $request);
            }

            return $orden;
        });

        return redirect()->route('laboratorio.show', $orden)->with('ok', 'Orden '.$orden->numero.' creada.');
    }

    /** Correlativo por clínica, sin huecos ni duplicados aunque dos personas creen órdenes a la vez. */
    private function siguienteNumero(): string
    {
        DB::select('SELECT pg_advisory_xact_lock(?, ?)', [7301, auth()->user()->empresa_id]);
        $ultimo = OrdenLaboratorio::max(DB::raw("CAST(substring(numero from 4) AS integer)")) ?? 0;

        return 'OL-'.str_pad((string) ($ultimo + 1), 6, '0', STR_PAD_LEFT);
    }

    public function show(OrdenLaboratorio $orden)
    {
        $orden->load('laboratorio', 'paciente', 'planItem.servicio', 'eventos.usuario', 'reenvioDe');

        return view('laboratorio.show', [
            'orden' => $orden,
            'reenvios' => OrdenLaboratorio::where('reenvio_de_id', $orden->id)->get(),
            'cita' => \App\Domain\Agenda\Modelos\Cita::where('orden_laboratorio_id', $orden->id)->whereNotIn('estado', ['cancelada'])->orderByDesc('inicia_en')->first(),
        ]);
    }

    public function estado(Request $request, OrdenLaboratorio $orden)
    {
        $datos = $request->validate([
            'estado' => ['required', Rule::in(OrdenLaboratorio::TRANSICIONES[$orden->estado] ?? [])],
            'nota' => [Rule::requiredIf($request->input('estado') === 'anulada'), 'nullable', 'max:1000'],
            'fecha' => ['nullable', 'date'],
        ], ['estado.in' => 'Esa orden no puede pasar a ese estado.', 'nota.required' => 'Escribe por qué se anula.']);

        DB::transaction(fn () => $this->cambiar($orden, $datos['estado'], $request, $datos['nota'] ?? null, $datos['fecha'] ?? null));

        return back()->with('ok', 'Orden '.OrdenLaboratorio::ESTADOS[$datos['estado']].'.');
    }

    private function cambiar(OrdenLaboratorio $orden, string $estado, Request $request, ?string $nota = null, ?string $fecha = null): void
    {
        $fecha ??= now(config('agendadent.zona_horaria'))->toDateString();
        $anterior = $orden->estado;
        $orden->estado = $estado;
        match ($estado) {
            'enviada' => $orden->enviado_el = $fecha,
            'recibida' => $orden->recibido_el = $fecha,
            'instalada' => $orden->instalado_el = $fecha,
            default => null,
        };
        if ($estado === 'enviada' && ! $orden->prometido_para_el) {
            $orden->prometido_para_el = \Illuminate\Support\Carbon::parse($fecha)->addDays($orden->laboratorio->dias_entrega_promedio);
        }
        $orden->save();
        $this->evento($orden, $anterior, $estado, $request, $nota);
    }

    private function evento(OrdenLaboratorio $orden, ?string $anterior, string $nuevo, Request $request, ?string $nota = null): void
    {
        OrdenLaboratorioEvento::create([
            'orden_id' => $orden->id, 'estado_anterior' => $anterior, 'estado_nuevo' => $nuevo,
            'ocurrio_en' => now(), 'usuario_id' => $request->user()->id, 'nota' => $nota,
        ]);
    }

    /** El trabajo no sirvió: se cierra la orden como reenviada y nace una nueva ligada a ella. */
    public function reenviar(Request $request, OrdenLaboratorio $orden)
    {
        abort_unless(in_array('reenviada', OrdenLaboratorio::TRANSICIONES[$orden->estado] ?? [], true), 409, 'Solo se reenvía un trabajo que ya llegó.');
        $datos = $request->validate(['motivo' => ['required', 'max:1000'], 'costo' => ['nullable', 'numeric', 'min:0']], ['motivo.required' => 'Escribe qué hay que corregir.']);

        $nueva = DB::transaction(function () use ($orden, $datos, $request) {
            $this->cambiar($orden, 'reenviada', $request, $datos['motivo']);
            $nueva = $orden->replicate(['uuid', 'numero', 'estado', 'enviado_el', 'recibido_el', 'instalado_el', 'gasto_id', 'comprobante_proveedor', 'prometido_para_el']);
            $nueva->fill([
                'numero' => $this->siguienteNumero(), 'estado' => 'borrador', 'reenvio_de_id' => $orden->id,
                'motivo_reenvio' => $datos['motivo'], 'costo' => $datos['costo'] ?? 0, 'creado_por_id' => $request->user()->id,
            ])->save();
            $this->evento($nueva, null, 'borrador', $request, 'Reenvío de '.$orden->numero);
            $this->cambiar($nueva, 'enviada', $request);

            return $nueva;
        });

        return redirect()->route('laboratorio.show', $nueva)->with('ok', 'Reenvío '.$nueva->numero.' enviado al laboratorio.');
    }

    /** El costo del trabajo entra a gastos (categoría Laboratorio) una sola vez. */
    public function registrarGasto(Request $request, OrdenLaboratorio $orden, RegistrarGasto $registrar)
    {
        abort_if($orden->gasto_id, 409, 'Esta orden ya tiene su gasto registrado.');
        abort_unless($orden->recibido_el, 409, 'El gasto se registra cuando el trabajo llega.');
        $datos = $request->validate([
            'subtotal' => ['required', 'numeric', 'min:0.01'],
            'igv' => ['nullable', 'numeric', 'min:0'],
            'tipo_comprobante' => ['required', Rule::in(['factura', 'boleta', 'recibo_honorarios', 'sin_comprobante'])],
            'serie' => ['nullable', 'max:4'], 'numero' => ['nullable', 'max:12'],
            'forma_pago' => ['required', Rule::in(['tarjeta', 'transferencia', 'billetera', 'efectivo'])],
            'pagado' => ['nullable', 'boolean'],
        ]);
        CategoriaGasto::asegurarSemilla();
        $categoria = CategoriaGasto::where('nombre', 'Laboratorio')->firstOrFail();
        $orden->load('laboratorio', 'paciente');
        // Montos tal como vienen en el comprobante del laboratorio: no calculamos el impuesto.
        $subtotal = round((float) $datos['subtotal'], 2);
        $igv = round((float) ($datos['igv'] ?? 0), 2);
        $total = round($subtotal + $igv, 2);

        DB::transaction(function () use ($registrar, $datos, $orden, $categoria, $total, $subtotal, $igv, $request) {
            $gasto = $registrar->ejecutar([
                'categoria_id' => $categoria->id,
                'proveedor_ruc' => $orden->laboratorio->ruc,
                'proveedor_nombre' => $orden->laboratorio->razon_social,
                'descripcion' => 'Orden '.$orden->numero.' · '.OrdenLaboratorio::TIPOS[$orden->tipo_trabajo],
                'tipo_comprobante' => $datos['tipo_comprobante'],
                'serie' => $datos['serie'] ?? null, 'numero' => $datos['numero'] ?? null,
                'emitido_el' => now(config('agendadent.zona_horaria'))->toDateString(),
                'subtotal' => $subtotal, 'igv' => $igv,
                'forma_pago' => $datos['forma_pago'], 'pagado' => $request->boolean('pagado'),
            ], $orden->sede_id, $request->user());
            $orden->update(['gasto_id' => $gasto->id, 'costo' => $total, 'comprobante_proveedor' => trim(($datos['serie'] ?? '').'-'.($datos['numero'] ?? ''), '-') ?: null]);
        });

        return back()->with('ok', 'Gasto registrado en Gastos › Laboratorio.');
    }
}
