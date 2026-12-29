<?php

namespace App\Http\Controllers;

use App\Domain\Auditoria\RegistrarAccesoClinico;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\Recetas\Acciones\GestionarReceta;
use App\Domain\Recetas\Modelos\Receta;
use App\Support\SedeActiva;
use Illuminate\Http\Request;

class RecetaController extends Controller
{
    public function __construct(private RegistrarAccesoClinico $auditoria) {}

    public function create(Atencion $atencion)
    {
        return view('recetas.form', ['atencion' => $atencion->load('historiaClinica.paciente'), 'receta' => null,
            'items' => old('items', [['denominacion' => '', 'dosis' => '', 'frecuencia' => '', 'duracion' => '', 'indicaciones' => '']])]);
    }

    public function store(Request $request, Atencion $atencion, GestionarReceta $gestionar)
    {
        $receta = $gestionar->crear($atencion, $request->user(), $this->validar($request));
        $this->auditoria->registrar($request->user(), $atencion->historiaClinica->paciente_id, 'emitir_receta', "receta:{$receta->uuid}");

        return redirect()->route('recetas.show', $receta)->with('exito', 'Receta guardada como borrador. Revísala y fírmala para imprimirla.');
    }

    public function show(Request $request, Receta $receta)
    {
        $receta->load('items', 'profesional', 'atencion.historiaClinica.paciente');
        $this->auditoria->registrar($request->user(), $receta->atencion->historiaClinica->paciente_id, 'ver_receta', "receta:{$receta->uuid}");

        return view('recetas.show', ['receta' => $receta, 'paciente' => $receta->atencion->historiaClinica->paciente,
            'empresa' => $request->user()->empresa, 'sede' => SedeActiva::obtener(),
            'esAutor' => $request->user()->profesional()?->id === $receta->profesional_id]);
    }

    public function edit(Receta $receta)
    {
        abort_if($receta->estaFirmada(), 409, 'La receta está firmada y no admite cambios.');
        $receta->load('items', 'atencion.historiaClinica.paciente');

        return view('recetas.form', ['atencion' => $receta->atencion, 'receta' => $receta,
            'items' => old('items', $receta->items->map(fn ($i) => ['denominacion' => $i->denominacion_libre, 'dosis' => $i->dosis,
                'frecuencia' => $i->frecuencia, 'duracion' => $i->duracion, 'indicaciones' => $i->indicaciones])->all())]);
    }

    public function update(Request $request, Receta $receta, GestionarReceta $gestionar)
    {
        $gestionar->actualizar($receta, $request->user(), $this->validar($request));

        return redirect()->route('recetas.show', $receta)->with('exito', 'Cambios guardados.');
    }

    public function firmar(Request $request, Receta $receta, GestionarReceta $gestionar)
    {
        $gestionar->firmar($receta, $request->user());

        return redirect()->route('recetas.show', $receta)->with('exito', 'Receta firmada. Ya puedes imprimirla.');
    }

    private function validar(Request $request): array
    {
        $datos = $request->validate([
            'indicaciones_generales' => ['nullable', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.denominacion' => ['required', 'max:200'],
            'items.*.dosis' => ['required', 'max:100'],
            'items.*.frecuencia' => ['required', 'max:100'],
            'items.*.duracion' => ['required', 'max:100'],
            'items.*.indicaciones' => ['nullable', 'max:500'],
        ], ['required' => 'Obligatorio.', 'items.required' => 'Agrega al menos un medicamento.']);

        return ['indicaciones_generales' => $datos['indicaciones_generales'] ?? null, 'items' => array_values($datos['items'])];
    }
}
