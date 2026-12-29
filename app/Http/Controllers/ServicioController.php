<?php

namespace App\Http\Controllers;

use App\Domain\Catalogos\Modelos\Servicio;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ServicioController extends Controller
{
    public function index(Request $request)
    {
        $buscar = trim((string) $request->query('buscar', ''));
        $servicios = Servicio::when($buscar !== '', fn ($q) => $q->where(fn ($q) => $q->where('nombre', 'ilike', "%{$buscar}%")->orWhere('codigo', 'ilike', "%{$buscar}%")))
            ->orderByDesc('activo')->orderBy('nombre')->get();

        return view('servicios.index', compact('servicios', 'buscar'));
    }

    public function create()
    {
        return view('servicios.form', ['servicio' => new Servicio(['activo' => true])]);
    }

    public function store(Request $request)
    {
        $servicio = Servicio::create($this->validar($request));

        return redirect()->route('servicios.index')->with('exito', "Servicio «{$servicio->nombre}» creado.");
    }

    public function edit(Servicio $servicio)
    {
        return view('servicios.form', compact('servicio'));
    }

    public function update(Request $request, Servicio $servicio)
    {
        // Cambiar el precio de lista no toca planes aceptados: allí el precio está congelado.
        $servicio->update($this->validar($request, $servicio));

        return redirect()->route('servicios.index')->with('exito', "Servicio «{$servicio->nombre}» actualizado.");
    }

    private function validar(Request $request, ?Servicio $servicio = null): array
    {
        $datos = $request->validate([
            'codigo' => ['required', 'max:30', Rule::unique('servicio')->where('empresa_id', $request->user()->empresa_id)->ignore($servicio?->id)],
            'nombre' => ['required', 'max:255'],
            'cpms_codigo' => ['nullable', 'max:20'],
            'precio_lista' => ['required', 'numeric', 'min:0', 'max:999999'],
            'tipo_afectacion_igv' => ['required', Rule::in(array_keys(config('agendadent.afectaciones_igv')))],
        ], [
            'codigo.unique' => 'Ya existe un servicio con ese código.',
            'tipo_afectacion_igv.required' => 'Elige la afectación al IGV. No se asume ninguna por defecto.',
            'required' => 'Este campo es obligatorio.',
            'numeric' => 'Ingresa un monto válido.',
        ]);

        return $datos + ['requiere_pieza' => $request->boolean('requiere_pieza'), 'activo' => $request->boolean('activo')];
    }
}
