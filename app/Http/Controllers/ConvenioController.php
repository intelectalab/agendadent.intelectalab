<?php

namespace App\Http\Controllers;

use App\Domain\Catalogos\Modelos\Servicio;
use App\Domain\Convenios\Modelos\Convenio;
use App\Domain\Convenios\Modelos\ListaPrecio;
use App\Domain\Empresa\Modelos\Empresa;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ContextoEmpresa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Aranceles y convenios (§22): listas de precio, convenios y a qué convenio pertenece cada paciente. */
class ConvenioController extends Controller
{
    public function index()
    {
        return view('convenios.index', [
            'listas' => ListaPrecio::withCount('items', 'convenios')->orderByDesc('activa')->orderBy('nombre')->get(),
            'convenios' => Convenio::with('lista')->withCount('pacientes')->orderByDesc('activo')->orderBy('nombre')->get(),
            'umbral' => Empresa::whereKey(app(ContextoEmpresa::class)->empresaId())->value('umbral_avance_sin_pago_pct'),
        ]);
    }

    public function guardarLista(Request $request)
    {
        $datos = $request->validate([
            'nombre' => ['required', 'max:120'],
            'tipo' => ['required', Rule::in(array_keys(ListaPrecio::TIPOS))],
            'vigente_desde' => ['required', 'date_format:Y-m-d'],
            'vigente_hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:vigente_desde'],
        ], ['required' => 'Este campo es obligatorio.', 'after_or_equal' => 'Debe ser posterior al inicio.']);

        $lista = DB::transaction(function () use ($datos) {
            // Solo una lista particular activa: la nueva reemplaza a la anterior, que queda como histórico.
            if ($datos['tipo'] === 'particular') {
                ListaPrecio::where('tipo', 'particular')->where('activa', true)->update(['activa' => false]);
            }

            return ListaPrecio::create($datos + ['activa' => true]);
        });

        return redirect()->route('convenios.lista', $lista)->with('exito', 'Lista creada. Ahora pon los precios.');
    }

    public function lista(ListaPrecio $lista)
    {
        return view('convenios.lista', [
            'lista' => $lista,
            'servicios' => Servicio::where('activo', true)->orderBy('nombre')->get(),
            'items' => $lista->items()->get()->keyBy('servicio_id'),
        ]);
    }

    public function guardarPrecios(Request $request, ListaPrecio $lista)
    {
        $datos = $request->validate([
            'precios' => ['array'],
            'precios.*.precio' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'precios.*.descuento' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ], ['numeric' => 'Monto no válido.', 'max' => 'Valor fuera de rango.', 'min' => 'No puede ser negativo.']);

        $servicios = Servicio::whereIn('uuid', array_keys($datos['precios'] ?? []))->pluck('id', 'uuid');
        DB::transaction(function () use ($datos, $servicios, $lista) {
            foreach ($datos['precios'] ?? [] as $uuid => $fila) {
                if (! isset($servicios[$uuid])) {
                    continue;
                }
                if (! filled($fila['precio'] ?? null)) {
                    $lista->items()->where('servicio_id', $servicios[$uuid])->delete();

                    continue;
                }
                $lista->items()->updateOrCreate(['servicio_id' => $servicios[$uuid]], [
                    'precio' => $fila['precio'], 'descuento_max_porcentaje' => $fila['descuento'] ?: 0,
                ]);
            }
        });

        return back()->with('exito', 'Precios guardados. Los planes ya aceptados conservan el precio con que se aceptaron.');
    }

    public function estadoLista(ListaPrecio $lista)
    {
        DB::transaction(function () use ($lista) {
            if (! $lista->activa && $lista->tipo === 'particular') {
                ListaPrecio::where('tipo', 'particular')->where('activa', true)->update(['activa' => false]);
            }
            $lista->update(['activa' => ! $lista->activa]);
        });

        return back()->with('exito', $lista->activa ? 'Lista activada.' : 'Lista desactivada.');
    }

    public function guardarConvenio(Request $request)
    {
        $datos = $request->validate([
            'nombre' => ['required', 'max:150'],
            'ruc' => ['nullable', 'regex:/^\d{11}$/'],
            'tipo' => ['required', Rule::in(['convenio_corporativo', 'eps', 'iafas'])],
            'lista' => ['required', 'uuid'],
            'contacto' => ['nullable', 'max:120'],
            'telefono' => ['nullable', 'max:20'],
            'vigente_hasta' => ['nullable', 'date_format:Y-m-d'],
        ], ['required' => 'Este campo es obligatorio.', 'ruc.regex' => 'El RUC tiene 11 dígitos.']);
        $lista = ListaPrecio::where('uuid', $datos['lista'])->firstOrFail();

        Convenio::create([
            'nombre' => $datos['nombre'], 'ruc' => $datos['ruc'] ?? null, 'tipo' => $datos['tipo'], 'lista_precio_id' => $lista->id,
            'contacto' => $datos['contacto'] ?? null, 'telefono' => $datos['telefono'] ?? null, 'vigente_hasta' => $datos['vigente_hasta'] ?? null, 'activo' => true,
        ]);

        return back()->with('exito', 'Convenio registrado. Asígnalo a sus pacientes desde la ficha de cada uno.');
    }

    public function estadoConvenio(Convenio $convenio)
    {
        $convenio->update(['activo' => ! $convenio->activo]);

        return back()->with('exito', $convenio->activo ? 'Convenio activado.' : 'Convenio desactivado: sus pacientes vuelven a precio particular en los planes nuevos.');
    }

    public function umbral(Request $request)
    {
        $datos = $request->validate(['umbral' => ['nullable', 'numeric', 'min:1', 'max:100']], ['numeric' => 'Porcentaje no válido.', 'min' => 'Mínimo 1 %.', 'max' => 'Máximo 100 %.']);
        Empresa::whereKey(app(ContextoEmpresa::class)->empresaId())->update(['umbral_avance_sin_pago_pct' => $datos['umbral'] ?? null]);

        return back()->with('exito', filled($datos['umbral'] ?? null) ? 'Umbral guardado.' : 'Aviso desactivado.');
    }

    public function asignar(Request $request, Paciente $paciente)
    {
        $datos = $request->validate(['convenio' => ['nullable', 'uuid']]);
        $paciente->update(['convenio_id' => filled($datos['convenio'] ?? null) ? Convenio::where('uuid', $datos['convenio'])->value('id') : null]);

        return back()->with('exito', $paciente->convenio_id ? 'Convenio asignado. Los planes nuevos usarán sus precios.' : 'El paciente queda como particular.');
    }
}
