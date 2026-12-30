<?php

namespace App\Http\Controllers;

use App\Domain\Formularios\Modelos\FormularioAdmision;
use App\Domain\Formularios\Modelos\FormularioRespuesta;
use App\Domain\Pacientes\Modelos\Paciente;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Formularios de admisión versionados y sus respuestas (modelo-datos §8). */
class FormularioController extends Controller
{
    public function index()
    {
        $versiones = FormularioAdmision::withCount('respuestas')->orderBy('nombre')->orderByDesc('version')->get()->groupBy('grupo');

        return view('formularios.index', compact('versiones'));
    }

    public function create(Request $request)
    {
        $base = $request->filled('desde') ? FormularioAdmision::where('uuid', $request->query('desde'))->firstOrFail() : null;

        return view('formularios.form', [
            'base' => $base,
            'campos' => $base?->campos ?? ($request->boolean('sugerido') ? FormularioAdmision::normalizar(FormularioAdmision::SUGERIDO) : []),
        ]);
    }

    /** Guardar siempre crea una versión: las respuestas anteriores quedan con sus preguntas. */
    public function store(Request $request)
    {
        $request->validate(['nombre' => ['required', 'max:120'], 'campos' => ['required', 'array'], 'desde' => ['nullable', 'uuid']]);
        $campos = FormularioAdmision::normalizar($request->input('campos', []));
        if (! $campos) {
            return back()->withInput()->withErrors(['campos' => 'Agrega al menos una pregunta.']);
        }
        foreach ($campos as $c) {
            if ($c['tipo'] === 'opciones' && count($c['opciones'] ?? []) < 2) {
                return back()->withInput()->withErrors(['campos' => '«'.$c['etiqueta'].'» necesita al menos dos opciones separadas por comas.']);
            }
        }
        $base = $request->filled('desde') ? FormularioAdmision::where('uuid', $request->input('desde'))->firstOrFail() : null;

        $nuevo = DB::transaction(function () use ($request, $campos, $base) {
            $grupo = $base?->grupo ?? (string) Str::uuid();
            if ($base) {
                FormularioAdmision::where('grupo', $grupo)->update(['activo' => false]);
            }

            return FormularioAdmision::create([
                'grupo' => $grupo, 'nombre' => $request->input('nombre'), 'campos' => $campos,
                'version' => (int) FormularioAdmision::where('grupo', $grupo)->max('version') + 1,
                'activo' => true, 'en_portal' => $request->boolean('en_portal'), 'creado_por_id' => $request->user()->id,
            ]);
        });

        return redirect()->route('formularios.index')->with('exito', $nuevo->nombre.' · versión '.$nuevo->version.' publicada.');
    }

    public function activar(FormularioAdmision $formulario)
    {
        DB::transaction(function () use ($formulario) {
            $activo = ! $formulario->activo;
            FormularioAdmision::where('grupo', $formulario->grupo)->update(['activo' => false]);
            $formulario->update(['activo' => $activo]);
        });

        return back();
    }

    /** Recepción lo llena con el paciente presente (por ejemplo, en una tablet). */
    public function llenar(Paciente $paciente, FormularioAdmision $formulario)
    {
        return view('formularios.llenar', compact('paciente', 'formulario'));
    }

    public function guardarRespuesta(Request $request, Paciente $paciente, FormularioAdmision $formulario)
    {
        abort_unless($formulario->activo, 409, 'Esa versión del formulario ya no está vigente.');
        $datos = $request->validate(FormularioAdmision::reglas($formulario->campos), [], collect($formulario->campos)->mapWithKeys(fn ($c) => ['r.'.$c['clave'] => '«'.$c['etiqueta'].'»'])->all());
        $respuestas = $datos['r'] ?? [];
        $r = FormularioRespuesta::create([
            'formulario_id' => $formulario->id, 'version_formulario' => $formulario->version, 'campos' => $formulario->campos,
            'paciente_id' => $paciente->id, 'respuestas' => $respuestas, 'tiene_alertas' => FormularioAdmision::hayAlertas($formulario->campos, $respuestas),
            'origen' => 'clinica', 'completado_en' => now(), 'registrado_por_id' => $request->user()->id,
        ]);

        return redirect()->route('formularios.respuesta', $r)->with('exito', 'Respuestas guardadas.');
    }

    public function respuesta(Request $request, FormularioRespuesta $respuesta)
    {
        $respuesta->load('paciente', 'formulario', 'revisadoPor');
        app(\App\Domain\Auditoria\RegistrarAccesoClinico::class)->registrar($request->user(), $respuesta->paciente_id, 'ver_formulario_admision', 'formulario_respuesta:'.$respuesta->uuid);

        return view('formularios.respuesta', compact('respuesta'));
    }

    public function revisar(Request $request, FormularioRespuesta $respuesta)
    {
        abort_if($respuesta->revisado_por_id, 409, 'Ya fue revisado.');
        $respuesta->update(['revisado_por_id' => $request->user()->id, 'revisado_en' => now()]);

        return back()->with('exito', 'Marcado como revisado.');
    }
}
