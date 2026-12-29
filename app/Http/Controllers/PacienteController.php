<?php

namespace App\Http\Controllers;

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

        return view('pacientes.show', compact('paciente', 'historia', 'puedeVerHistoria', 'atenciones'));
    }
}
