<?php

namespace App\Http\Controllers;

use App\Domain\Consentimientos\Modelos\PlantillaConsentimiento;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Textos de consentimiento. Editar publica una versión nueva; la anterior se conserva. */
class PlantillaConsentimientoController extends Controller
{
    public function index()
    {
        $plantillas = PlantillaConsentimiento::orderBy('tipo')->orderBy('titulo')->orderByDesc('id')->get()->groupBy(fn ($p) => $p->tipo.'|'.$p->titulo);

        return view('consentimientos.plantillas', compact('plantillas'));
    }

    public function create(Request $request)
    {
        $base = $request->query('base') ? PlantillaConsentimiento::where('uuid', $request->query('base'))->first() : null;

        return view('consentimientos.plantilla-form', ['base' => $base]);
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(PlantillaConsentimiento::TIPOS))],
            'titulo' => ['required', 'max:160'],
            'texto' => ['required', 'max:20000'],
        ], ['required' => 'Este campo es obligatorio.']);

        DB::transaction(function () use ($datos) {
            $anteriores = PlantillaConsentimiento::where('tipo', $datos['tipo'])->where('titulo', $datos['titulo']);
            $numero = $anteriores->count() + 1;
            $anteriores->where('activa', true)->get()->each->update(['activa' => false]);
            PlantillaConsentimiento::create($datos + ['version' => 'v'.$numero, 'activa' => true]);
        });

        return redirect()->route('plantillas.index')->with('exito', 'Texto publicado. Las versiones anteriores se conservan para los consentimientos ya firmados.');
    }
}
