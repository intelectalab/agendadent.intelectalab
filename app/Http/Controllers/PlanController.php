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
        return view('planes.form', $this->datosFormulario() + [
            'paciente' => $paciente,
            'plan' => null,
            'items' => old('items', [['servicio' => '', 'pieza_fdi' => '', 'cantidad' => 1, 'precio_unitario' => '']]),
            'profesionalPorDefecto' => $request->user()->profesional()?->uuid,
        ]);
    }

    public function store(Request $request, Paciente $paciente, GuardarPlan $guardar)
    {
        $plan = $guardar->crear($paciente->historiaClinica, $this->validar($request), $request->user());

        return redirect()->route('planes.show', $plan)->with('exito', 'Plan de tratamiento guardado como borrador.');
    }

    public function show(PlanTratamiento $plan)
    {
        $plan->load(['items.servicio', 'cuotas' => fn ($q) => $q->withSum('aplicaciones', 'monto'), 'historiaClinica.paciente', 'profesional']);

        return view('planes.show', ['plan' => $plan, 'paciente' => $plan->historiaClinica->paciente]);
    }

    public function edit(PlanTratamiento $plan)
    {
        abort_unless($plan->esEditable(), 409, 'Un plan aceptado tiene el precio congelado y no se edita.');
        $plan->load('items.servicio', 'historiaClinica.paciente', 'profesional');

        return view('planes.form', $this->datosFormulario() + [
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
        $guardar->actualizar($plan, $this->validar($request));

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

    private function validar(Request $request): array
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
        $items = [];
        foreach ($datos['items'] as $i => $item) {
            if (! isset($servicios[$item['servicio']])) {
                throw \Illuminate\Validation\ValidationException::withMessages(["items.$i.servicio" => 'Procedimiento no válido.']);
            }
            $items[] = [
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

    private function datosFormulario(): array
    {
        return [
            'servicios' => Servicio::where('activo', true)->orderBy('nombre')->get(),
            'profesionales' => Profesional::orderBy('apellidos')->get(),
            'piezas' => PiezaFdi::orderBy('codigo')->pluck('codigo'),
        ];
    }
}
