<?php

namespace App\Http\Controllers;

use App\Domain\Catalogos\Modelos\PiezaFdi;
use App\Domain\Catalogos\Modelos\Servicio;
use App\Domain\Cobranza\Acciones\AceptarPlan;
use App\Domain\Cobranza\Acciones\CerrarPlan;
use App\Domain\Cobranza\Acciones\GuardarPlan;
use App\Domain\Cobranza\Modelos\PlanTratamiento;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Domain\Pacientes\Modelos\Paciente;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class PlanController extends Controller
{
    public function create(Request $request, Paciente $paciente)
    {
        return view('planes.form', $this->datosFormulario($paciente) + [
            'paciente' => $paciente,
            'plan' => null,
            'items' => old('items', [['servicio' => '', 'pieza_fdi' => '', 'cantidad' => 1, 'precio_unitario' => '']]),
            'profesionalPorDefecto' => $request->user()->profesional()?->uuid,
        ]);
    }

    public function store(Request $request, Paciente $paciente, GuardarPlan $guardar)
    {
        $plan = $guardar->crear($paciente->historiaClinica, $this->validar($request, $paciente), $request->user());

        return redirect()->route('planes.show', $plan)->with('exito', 'Plan de tratamiento guardado como borrador.');
    }

    public function show(PlanTratamiento $plan)
    {
        $plan->load(['items.servicio', 'items.ejecutadoPor', 'cuotas' => fn ($q) => $q->withSum('aplicaciones', 'monto'), 'historiaClinica.paciente', 'profesional']);

        return view('planes.show', [
            'plan' => $plan, 'paciente' => $plan->historiaClinica->paciente,
            'profesionales' => Profesional::orderBy('apellidos')->get(),
            'atenciones' => \App\Domain\HistoriaClinica\Modelos\Atencion::where('historia_clinica_id', $plan->historia_clinica_id)->orderByDesc('id')->limit(15)->get(),
        ]);
    }

    public function edit(PlanTratamiento $plan)
    {
        abort_unless($plan->esEditable(), 409, 'Un plan aceptado tiene el precio congelado y no se edita.');
        $plan->load('items.servicio', 'historiaClinica.paciente', 'profesional');

        return view('planes.form', $this->datosFormulario($plan->historiaClinica->paciente) + [
            'paciente' => $plan->historiaClinica->paciente,
            'plan' => $plan,
            'items' => old('items', $plan->items->map(fn ($i) => [
                'servicio' => $i->servicio->uuid, 'pieza_fdi' => $i->pieza_fdi, 'cantidad' => $i->cantidad, 'precio_unitario' => $i->precio_unitario,
            ])->all()),
            'profesionalPorDefecto' => $plan->profesional?->uuid,
        ]);
    }

    public function update(Request $request, PlanTratamiento $plan, GuardarPlan $guardar)
    {
        $guardar->actualizar($plan, $this->validar($request, $plan->historiaClinica->paciente));

        return redirect()->route('planes.show', $plan)->with('exito', 'Plan actualizado.');
    }

    public function aceptar(Request $request, PlanTratamiento $plan, AceptarPlan $aceptar)
    {
        $datos = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['integer'],
            'cuotas' => ['required', 'integer', 'min:1', 'max:36'],
            'primer_vencimiento' => ['required', 'date_format:Y-m-d'],
        ], ['items.required' => 'Marca al menos un procedimiento aceptado.']);

        $aceptar->ejecutar($plan, array_map('intval', $datos['items']), (int) $datos['cuotas'], CarbonImmutable::createFromFormat('Y-m-d', $datos['primer_vencimiento']));

        return redirect()->route('planes.show', $plan)->with('exito', 'Plan aceptado. Precios congelados y cuotas generadas.');
    }

    /** Crea otra opción que compite con este plan: el paciente elegirá una. */
    public function alternativa(Request $request, PlanTratamiento $plan)
    {
        abort_unless($plan->esEditable(), 409, 'Solo se ofrecen alternativas mientras el plan no está aceptado.');
        $datos = $request->validate([
            'etiqueta_actual' => [$plan->grupo_alternativas_id ? 'nullable' : 'required', 'max:80'],
            'etiqueta_nueva' => ['required', 'max:80'],
        ], ['required' => 'Ponle un nombre a cada opción.']);

        $nueva = \Illuminate\Support\Facades\DB::transaction(function () use ($plan, $datos, $request) {
            if (! $plan->grupo_alternativas_id) {
                $plan->update(['grupo_alternativas_id' => (string) \Illuminate\Support\Str::uuid(), 'etiqueta_alternativa' => $datos['etiqueta_actual']]);
            }
            $nueva = $plan->replicate(['uuid', 'aceptado_en', 'monto_total', 'descartada_en', 'descartada_por_id']);
            $nueva->fill([
                'estado' => 'borrador',
                'etiqueta_alternativa' => $datos['etiqueta_nueva'],
                'version' => PlanTratamiento::where('historia_clinica_id', $plan->historia_clinica_id)->max('version') + 1,
                'creado_por_id' => $request->user()->id,
            ])->save();
            foreach ($plan->items as $item) {
                $nueva->items()->create($item->only(['pieza_fdi', 'superficie', 'procedimiento_id', 'precio_unitario', 'cantidad', 'sesiones_previstas', 'profesional_asignado_id', 'lista_precio_id']) + ['estado' => 'propuesto']);
            }

            return $nueva;
        });

        return redirect()->route('planes.edit', $nueva)->with('exito', 'Alternativa creada con los mismos procedimientos. Ajústala y guárdala.');
    }

    public function rechazar(PlanTratamiento $plan, CerrarPlan $cerrar)
    {
        $cerrar->rechazar($plan);

        return redirect()->route('planes.show', $plan)->with('exito', 'Plan marcado como rechazado por el paciente.');
    }

    public function anular(PlanTratamiento $plan, CerrarPlan $cerrar)
    {
        $cerrar->anular($plan);

        return redirect()->route('planes.show', $plan)->with('exito', 'Plan anulado.');
    }

    private function validar(Request $request, \App\Domain\Pacientes\Modelos\Paciente $paciente): array
    {
        $datos = $request->validate([
            'titulo' => ['required', 'max:120'],
            'observaciones' => ['nullable', 'max:2000'],
            'vigente_hasta' => ['nullable', 'date_format:Y-m-d'],
            'profesional' => ['nullable', 'uuid'],
            'items' => ['required', 'array', 'min:1', 'max:60'],
            'items.*.servicio' => ['required', 'uuid'],
            'items.*.pieza_fdi' => ['nullable', 'integer'],
            'items.*.cantidad' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.precio_unitario' => ['required', 'numeric', 'min:0', 'max:999999'],
        ], [
            'required' => 'Este campo es obligatorio.',
            'items.*.servicio.required' => 'Elige el procedimiento.',
            'items.*.precio_unitario.numeric' => 'Precio no válido.',
        ]);

        $servicios = Servicio::whereIn('uuid', collect($datos['items'])->pluck('servicio'))->pluck('id', 'uuid');
        $precios = app(\App\Domain\Convenios\Acciones\ResolverPrecio::class)->paraPaciente($paciente, Servicio::whereIn('id', $servicios->values())->get());
        $items = [];
        foreach ($datos['items'] as $i => $item) {
            if (! isset($servicios[$item['servicio']])) {
                throw \Illuminate\Validation\ValidationException::withMessages(["items.$i.servicio" => 'Procedimiento no válido.']);
            }
            $precio = $precios[$servicios[$item['servicio']]];
            $minimo = round((float) $precio['precio'] * (1 - $precio['descuento_max'] / 100), 2);
            if ($precio['lista_precio_id'] && (float) $item['precio_unitario'] < $minimo) {
                throw \Illuminate\Validation\ValidationException::withMessages(["items.$i.precio_unitario" => "Con la lista «{$precio['origen']}» el precio mínimo es S/ ".number_format($minimo, 2).'.']);
            }
            $items[] = [
                'lista_precio_id' => $precio['lista_precio_id'],
                'servicio_id' => $servicios[$item['servicio']],
                'pieza_fdi' => filled($item['pieza_fdi'] ?? null) ? (int) $item['pieza_fdi'] : null,
                'cantidad' => (int) $item['cantidad'],
                'precio_unitario' => $item['precio_unitario'],
            ];
        }

        return [
            'titulo' => $datos['titulo'],
            'observaciones' => $datos['observaciones'] ?? null,
            'vigente_hasta' => $datos['vigente_hasta'] ?? null,
            'profesional_id' => filled($datos['profesional'] ?? null) ? Profesional::where('uuid', $datos['profesional'])->value('id') : null,
            'items' => $items,
        ];
    }

    private function datosFormulario(\App\Domain\Pacientes\Modelos\Paciente $paciente): array
    {
        $servicios = Servicio::where('activo', true)->orderBy('nombre')->get();

        return [
            'servicios' => $servicios,
            'precios' => app(\App\Domain\Convenios\Acciones\ResolverPrecio::class)->paraPaciente($paciente->loadMissing('convenio.lista'), $servicios),
            'profesionales' => Profesional::orderBy('apellidos')->get(),
            'piezas' => PiezaFdi::orderBy('codigo')->pluck('codigo'),
        ];
    }

    /** Marca un tratamiento del plan como hecho: quién, cuándo y en qué atención. Origina la comisión. */
    public function ejecutarItem(Request $request, PlanTratamiento $plan, int $item)
    {
        $item = $plan->items()->whereKey($item)->firstOrFail();
        abort_unless($plan->estaAceptado() && $item->estado === 'aceptado', 409, 'Solo se ejecuta un tratamiento aceptado.');
        $zona = config('agendadent.zona_horaria');
        $datos = $request->validate([
            'profesional' => ['required', 'uuid'],
            'atencion' => ['nullable', 'uuid'],
            'fecha' => ['required', 'date', 'before_or_equal:'.now($zona)->toDateString()],
        ], ['fecha.before_or_equal' => 'No se marca como hecho algo con fecha futura.']);
        $profesional = Profesional::where('uuid', $datos['profesional'])->firstOrFail();
        $atencion = ! empty($datos['atencion'])
            ? \App\Domain\HistoriaClinica\Modelos\Atencion::where('uuid', $datos['atencion'])->where('historia_clinica_id', $plan->historia_clinica_id)->firstOrFail()
            : null;
        $item->update([
            'estado' => 'ejecutado', 'ejecutado_por_id' => $profesional->id, 'atencion_id' => $atencion?->id,
            'ejecutado_en' => $datos['fecha'] === now($zona)->toDateString() ? now() : CarbonImmutable::parse($datos['fecha'].' 12:00', $zona)->utc(),
        ]);

        if (\App\Domain\Inventario\Modelos\ServicioInsumo::where('servicio_id', $item->procedimiento_id)->exists()) {
            return redirect()->route('planes.items.insumos', [$plan, $item->id])->with('ok', $item->servicio->nombre.' marcado como ejecutado. Confirma los insumos que se usaron.');
        }

        return back()->with('ok', $item->servicio->nombre.' marcado como ejecutado.');
    }
}
