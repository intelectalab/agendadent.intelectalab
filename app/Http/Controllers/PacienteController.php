<?php

namespace App\Http\Controllers;

use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Cobranza\Modelos\Pago;
use App\Domain\Cobranza\Modelos\PlanTratamiento;
use App\Domain\Auditoria\RegistrarAccesoClinico;
use App\Domain\Pacientes\Acciones\RegistrarPaciente;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Http\Requests\RegistrarPacienteRequest;
use Illuminate\Http\Request;

class PacienteController extends Controller
{
    public function index(Request $request)
    {
        $buscar = trim((string) $request->query('buscar'));

        $pacientes = Paciente::with('historiaClinica')
            ->when($buscar !== '', function ($q) use ($buscar) {
                $q->where(function ($q) use ($buscar) {
                    $q->where('numero_documento', 'like', "%{$buscar}%")
                        ->orWhereRaw("concat_ws(' ', nombres, apellido_paterno, apellido_materno) ilike ?", ["%{$buscar}%"]);
                });
            })
            ->orderBy('apellido_paterno')->orderBy('nombres')
            ->limit(100)
            ->get();

        return view('pacientes.index', compact('pacientes', 'buscar'));
    }

    public function create()
    {
        return view('pacientes.create');
    }

    public function store(RegistrarPacienteRequest $request, RegistrarPaciente $registrar)
    {
        $paciente = $registrar->ejecutar($request->datosPaciente());

        return redirect()->route('pacientes.show', $paciente)
            ->with('exito', "Paciente registrado con historia clínica {$paciente->historiaClinica->numero}.");
    }

    public function show(Request $request, Paciente $paciente, RegistrarAccesoClinico $auditoria)
    {
        $historia = $paciente->historiaClinica;
        $puedeVerHistoria = $request->user()->tienePermiso('ver_historia_clinica');
        $atenciones = collect();

        if ($puedeVerHistoria && $historia) {
            $auditoria->registrar($request->user(), $paciente->id, 'ver_historia_clinica', "historia_clinica:{$historia->uuid}");
            $atenciones = $historia->atenciones()->with(['profesional', 'corregidaPor'])->latest('creado_en')->get();
        }

        $usuario = $request->user();
        $planes = collect();
        $pagos = collect();
        $deuda = 0.0;
        if ($usuario->tienePermiso('ver_planes') && $historia) {
            $planes = PlanTratamiento::with(['items', 'cuotas'])->where('historia_clinica_id', $historia->id)->latest('creado_en')->get();
            $pagos = Pago::where('paciente_id', $paciente->id)->latest('recibido_en')->limit(5)->get();
            $deuda = round($planes->sum(fn ($p) => $p->saldo()), 2);
        }
        $citas = $usuario->tienePermiso('ver_agenda')
            ? Cita::with('profesional')->where('paciente_id', $paciente->id)->where('inicia_en', '>=', now()->startOfDay())
                ->whereIn('estado', ['programada', 'confirmada', 'en_sala_espera', 'en_atencion'])->orderBy('inicia_en')->limit(5)->get()
            : collect();

        return view('pacientes.show', compact('paciente', 'historia', 'puedeVerHistoria', 'atenciones', 'planes', 'pagos', 'deuda', 'citas'));
    }

    /** Ley 29733: qué mensajes acepta el paciente. Retirar el permiso de campañas deja la fecha. */
    public function preferencias(Request $request, Paciente $paciente)
    {
        $pref = \App\Domain\Controles\Modelos\PreferenciaContacto::firstOrNew(['paciente_id' => $paciente->id]);
        $campanias = $request->boolean('acepta_campanias');
        $pref->acepta_recordatorios = $request->boolean('acepta_recordatorios');
        if ($pref->exists && $pref->acepta_campanias && ! $campanias) {
            $pref->revocado_en = now();
        }
        if ($campanias) {
            $pref->revocado_en = null;
        }
        $pref->acepta_campanias = $campanias;
        $pref->save();

        return back()->with('exito', 'Preferencias de contacto guardadas.');
    }
}
