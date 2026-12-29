<?php

namespace App\Http\Controllers;

use App\Domain\Agenda\Acciones\CambiarEstadoCita;
use App\Domain\Agenda\Acciones\ProgramarCita;
use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Agenda\Modelos\Sillon;
use App\Domain\Empresa\Modelos\Sede;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Http\Requests\CitaRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AgendaController extends Controller
{
    public function index(Request $request)
    {
        $zona = config('agendadent.zona_horaria');
        $fecha = $this->fecha($request->query('fecha'));
        $sedes = Sede::orderBy('id')->get();
        $sede = $sedes->firstWhere('uuid', $request->query('sede')) ?? $sedes->first();

        $sillones = Sillon::where('sede_id', $sede?->id)->where('activo', true)->orderBy('nombre')->get();
        $desde = $fecha->copy()->startOfDay()->utc();
        $hasta = $fecha->copy()->endOfDay()->utc();

        $citas = Cita::with(['paciente', 'profesional'])
            ->where('sede_id', $sede?->id)
            ->whereBetween('inicia_en', [$desde, $hasta])
            ->orderBy('inicia_en')
            ->get();

        $salaDeEspera = $citas->where('estado', 'en_sala_espera')->sortBy('llego_el');

        return view('agenda.index', [
            'fecha' => $fecha,
            'sedes' => $sedes,
            'sede' => $sede,
            'sillones' => $sillones,
            'citas' => $citas->whereNotIn('estado', ['cancelada']),
            'canceladas' => $citas->where('estado', 'cancelada'),
            'salaDeEspera' => $salaDeEspera,
            'zona' => $zona,
            'config' => config('agendadent.agenda'),
        ]);
    }

    public function create(Request $request)
    {
        return view('agenda.form', $this->datosFormulario() + [
            'cita' => null,
            'valores' => [
                'paciente' => $request->query('paciente'),
                'sillon' => $request->query('sillon'),
                'fecha' => $this->fecha($request->query('fecha'))->format('Y-m-d'),
                'hora' => $request->query('hora', '09:00'),
                'duracion' => 30,
                'profesional' => $request->user()->profesional()?->uuid,
                'motivo' => null,
            ],
        ]);
    }

    public function store(CitaRequest $request, ProgramarCita $programar)
    {
        $cita = $programar->crear($request->datosCita(), $request->user());

        return redirect()->route('agenda.index', ['fecha' => $cita->inicia_en->timezone(config('agendadent.zona_horaria'))->format('Y-m-d')])
            ->with('exito', "Cita programada para {$cita->paciente->nombreCompleto()}.");
    }

    public function show(Cita $cita)
    {
        $cita->load(['paciente.historiaClinica', 'profesional', 'sillon.sede', 'atencion']);

        return view('agenda.show', ['cita' => $cita, 'zona' => config('agendadent.zona_horaria')]);
    }

    public function edit(Cita $cita)
    {
        abort_unless($cita->esEditable(), 409, 'Solo se reprograma una cita programada o confirmada.');
        $zona = config('agendadent.zona_horaria');
        $cita->load(['paciente', 'profesional', 'sillon']);

        return view('agenda.form', $this->datosFormulario() + [
            'cita' => $cita,
            'valores' => [
                'paciente' => $cita->paciente->uuid,
                'sillon' => $cita->sillon->uuid,
                'profesional' => $cita->profesional->uuid,
                'fecha' => $cita->inicia_en->timezone($zona)->format('Y-m-d'),
                'hora' => $cita->inicia_en->timezone($zona)->format('H:i'),
                'duracion' => (int) $cita->inicia_en->diffInMinutes($cita->termina_en),
                'motivo' => $cita->motivo,
            ],
        ]);
    }

    public function update(CitaRequest $request, Cita $cita, ProgramarCita $programar)
    {
        $programar->reprogramar($cita, $request->datosCita());

        return redirect()->route('agenda.citas.show', $cita)->with('exito', 'Cita reprogramada.');
    }

    /** Mover una cita arrastrándola en la agenda: cambia hora y sillón, conserva duración y profesional. */
    public function mover(Request $request, Cita $cita, ProgramarCita $programar)
    {
        $datos = $request->validate([
            'sillon' => ['required', 'uuid'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'hora' => ['required', 'date_format:H:i'],
        ]);
        $sillon = Sillon::where('uuid', $datos['sillon'])->where('activo', true)->first();
        if (! $sillon) {
            return response()->json(['mensaje' => 'Ese sillón no está disponible.'], 422);
        }
        $inicio = \Illuminate\Support\Carbon::createFromFormat('Y-m-d H:i', $datos['fecha'].' '.$datos['hora'], config('agendadent.zona_horaria'))->utc();
        $duracion = $cita->inicia_en->diffInMinutes($cita->termina_en);

        try {
            $programar->reprogramar($cita, [
                'sillon_id' => $sillon->id,
                'profesional_id' => $cita->profesional_id,
                'inicia_en' => $inicio,
                'termina_en' => $inicio->copy()->addMinutes($duracion),
                'motivo' => $cita->motivo,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['mensaje' => collect($e->errors())->flatten()->first()], 422);
        }

        $mensaje = 'Cita de '.$cita->paciente->nombreCompleto().' movida a las '.$datos['hora'].' en '.$sillon->nombre.'.';
        session()->flash('exito', $mensaje);

        return response()->json(['mensaje' => $mensaje]);
    }

    public function estado(Request $request, Cita $cita, CambiarEstadoCita $cambiar)
    {
        $datos = $request->validate([
            'estado' => ['required', 'in:'.implode(',', array_keys(Cita::ESTADOS))],
            'motivo' => ['nullable', 'max:500'],
        ]);
        $cambiar->ejecutar($cita, $datos['estado'], $datos['motivo'] ?? null);

        return back()->with('exito', 'La cita pasó a «'.Cita::ESTADOS[$datos['estado']].'».');
    }

    private function datosFormulario(): array
    {
        return [
            'pacientes' => Paciente::orderBy('apellido_paterno')->orderBy('nombres')->limit(1000)->get(),
            'profesionales' => Profesional::orderBy('apellidos')->get(),
            'sillones' => Sillon::with('sede')->where('activo', true)->orderBy('sede_id')->orderBy('nombre')->get(),
            'duraciones' => config('agendadent.agenda.duraciones'),
        ];
    }

    private function fecha(?string $valor): Carbon
    {
        $zona = config('agendadent.zona_horaria');
        try {
            return $valor ? Carbon::createFromFormat('Y-m-d', $valor, $zona)->startOfDay() : Carbon::now($zona)->startOfDay();
        } catch (\Throwable) {
            return Carbon::now($zona)->startOfDay();
        }
    }
}
