<?php

namespace App\Http\Controllers;

use App\Domain\Agenda\Modelos\ListaEspera;
use App\Domain\Catalogos\Modelos\Servicio;
use App\Domain\Empresa\Modelos\Sede;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Domain\Pacientes\Modelos\Paciente;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ListaEsperaController extends Controller
{
    public function index(Request $request)
    {
        ListaEspera::vencerPasadas();
        $ver = $request->query('ver', 'activa');

        return view('lista-espera.index', [
            'ver' => $ver,
            'entradas' => ListaEspera::with('paciente', 'profesional', 'servicio', 'cita')
                ->when($ver === 'activa', fn ($q) => $q->where('estado', 'activa'), fn ($q) => $q->where('estado', '!=', 'activa')->limit(100))
                ->orderByRaw("prioridad = 'alta' DESC")->orderBy('registrada_el')->get(),
            'pacientes' => Paciente::orderBy('apellido_paterno')->orderBy('nombres')->get(),
            'profesionales' => Profesional::orderBy('apellidos')->get(),
            'servicios' => Servicio::where('activo', true)->orderBy('nombre')->get(),
            'sedes' => Sede::orderBy('id')->get(),
            'pacienteElegido' => $request->query('paciente'),
        ]);
    }

    public function store(Request $request)
    {
        $hoy = now(config('agendadent.zona_horaria'))->toDateString();
        $datos = $request->validate([
            'paciente' => ['required', 'uuid'],
            'sede' => ['nullable', 'uuid'],
            'profesional' => ['nullable', 'uuid'],
            'servicio' => ['nullable', 'uuid'],
            'prioridad' => ['required', Rule::in(['normal', 'alta'])],
            'turno' => ['required', Rule::in(array_keys(ListaEspera::TURNOS))],
            'disponible_desde' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$hoy],
            'disponible_hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:disponible_desde'],
            'notas' => ['nullable', 'max:500'],
        ], ['required' => 'Este campo es obligatorio.', 'after_or_equal' => 'Revisa las fechas.']);
        $paciente = Paciente::where('uuid', $datos['paciente'])->firstOrFail();
        $sede = filled($datos['sede'] ?? null) ? Sede::where('uuid', $datos['sede'])->firstOrFail() : Sede::orderBy('id')->firstOrFail();
        if (ListaEspera::where('sede_id', $sede->id)->where('paciente_id', $paciente->id)->where('estado', 'activa')->exists()) {
            return back()->withErrors(['paciente' => 'Este paciente ya está en la lista de espera de la sede.'])->withInput();
        }

        ListaEspera::create([
            'sede_id' => $sede->id,
            'paciente_id' => $paciente->id,
            'profesional_id' => filled($datos['profesional'] ?? null) ? Profesional::where('uuid', $datos['profesional'])->value('id') : null,
            'servicio_id' => filled($datos['servicio'] ?? null) ? Servicio::where('uuid', $datos['servicio'])->value('id') : null,
            'prioridad' => $datos['prioridad'], 'turno' => $datos['turno'],
            'disponible_desde' => $datos['disponible_desde'], 'disponible_hasta' => $datos['disponible_hasta'] ?? null,
            'notas' => $datos['notas'] ?? null, 'estado' => 'activa',
            'registrada_el' => now(), 'registrada_por_id' => $request->user()->id,
        ]);

        return redirect()->route('lista-espera.index')->with('exito', $paciente->nombreCompleto().' quedó en la lista de espera.');
    }

    public function cancelar(ListaEspera $entrada)
    {
        abort_unless($entrada->estado === 'activa', 409);
        $entrada->update(['estado' => 'cancelada']);

        return back()->with('exito', 'Sacado de la lista de espera.');
    }
}
