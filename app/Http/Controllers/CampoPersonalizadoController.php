<?php

namespace App\Http\Controllers;

use App\Domain\Campos\Modelos\CampoPersonalizado;
use App\Domain\Campos\Modelos\ValorCampoPersonalizado;
use App\Domain\Estetica\Modelos\SesionEstetica;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\Ortodoncia\Modelos\CasoOrtodoncia;
use App\Domain\Pacientes\Modelos\Paciente;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CampoPersonalizadoController extends Controller
{
    private const ENTIDADES = [
        'paciente' => [Paciente::class, 'registrar_paciente'],
        'atencion' => [Atencion::class, 'registrar_atencion'],
        'caso_ortodoncia' => [CasoOrtodoncia::class, 'registrar_atencion'],
        'sesion_estetica' => [SesionEstetica::class, 'registrar_atencion'],
    ];

    public function index()
    {
        return view('campos.index', ['campos' => CampoPersonalizado::orderBy('ambito')->orderBy('orden')->orderBy('id')->get()->groupBy('ambito')]);
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request, true);
        $clave = Str::of($datos['etiqueta'])->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->limit(50, '')->value();
        $clave = preg_match('/^[a-z]/', $clave) ? $clave : 'campo_'.$clave;
        if (in_array($clave, ['motivo_consulta', 'anamnesis', 'examen_estomatologico', 'diagnostico_cie10', 'plan_terapeutico'], true)
            || CampoPersonalizado::where('ambito', $datos['ambito'])->where('clave', $clave)->exists()) {
            throw ValidationException::withMessages(['etiqueta' => 'Ya existe un campo con ese nombre o coincide con un campo normado de la historia clínica.']);
        }
        CampoPersonalizado::create([
            'ambito' => $datos['ambito'], 'clave' => $clave, 'etiqueta' => $datos['etiqueta'], 'tipo' => $datos['tipo'],
            'especialidad' => $datos['especialidad'] ?? null, 'opciones' => $datos['opciones'], 'obligatorio' => $request->boolean('obligatorio'),
            'orden' => (int) CampoPersonalizado::where('ambito', $datos['ambito'])->max('orden') + 1, 'activo' => true,
        ]);

        return back()->with('exito', 'Campo agregado a '.mb_strtolower(CampoPersonalizado::AMBITOS[$datos['ambito']]).'.');
    }

    public function update(Request $request, CampoPersonalizado $campo)
    {
        $datos = $this->validar($request, false, $campo);
        $campo->update([
            'etiqueta' => $datos['etiqueta'], 'opciones' => $campo->tipo === 'seleccion' ? $datos['opciones'] : null,
            'obligatorio' => $request->boolean('obligatorio'), 'activo' => $request->boolean('activo'),
            'especialidad' => $datos['especialidad'] ?? null,
        ]);

        return back()->with('exito', 'Campo actualizado.');
    }

    /** Guarda los valores de los campos propios de una ficha. Si la atención está firmada, la base lo impide. */
    public function guardarValores(Request $request, string $ambito, string $entidad)
    {
        abort_unless(isset(self::ENTIDADES[$ambito]), 404);
        [$clase, $permiso] = self::ENTIDADES[$ambito];
        abort_unless($request->user()->tienePermiso($permiso), 403);
        $modelo = $clase::where('uuid', $entidad)->firstOrFail();
        $campos = CampoPersonalizado::delAmbito($ambito);

        $reglas = $campos->mapWithKeys(fn ($c) => ['campos.'.$c->uuid => $c->regla()])->all();
        $nombres = $campos->mapWithKeys(fn ($c) => ['campos.'.$c->uuid => $c->etiqueta])->all();
        $datos = $request->validate($reglas, ['required' => 'Completa «:attribute».'], $nombres);

        try {
            DB::transaction(function () use ($campos, $datos, $modelo) {
                foreach ($campos as $c) {
                    $valor = $datos['campos'][$c->uuid] ?? null;
                    $valor = $valor === null || $valor === '' ? null : (string) $valor;
                    ValorCampoPersonalizado::updateOrCreate(['campo_id' => $c->id, 'entidad_id' => $modelo->id], ['valor' => $valor]);
                }
            });
        } catch (\Illuminate\Database\QueryException $e) {
            if (str_contains($e->getMessage(), 'atencion firmada')) {
                throw ValidationException::withMessages(['campos' => 'La atención ya está firmada: sus datos no se modifican.']);
            }
            throw $e;
        }

        return back()->with('exito', 'Datos adicionales guardados.');
    }

    private function validar(Request $request, bool $nuevo, ?CampoPersonalizado $campo = null): array
    {
        $datos = $request->validate([
            'ambito' => [$nuevo ? 'required' : 'nullable', Rule::in(array_keys(CampoPersonalizado::AMBITOS))],
            'tipo' => [$nuevo ? 'required' : 'nullable', Rule::in(array_keys(CampoPersonalizado::TIPOS))],
            'etiqueta' => ['required', 'max:120'],
            'especialidad' => ['nullable', 'max:60'],
            'opciones' => ['nullable', 'string', 'max:2000'],
        ], ['required' => 'Este campo es obligatorio.']);
        $tipo = $campo?->tipo ?? $datos['tipo'];
        $opciones = collect(preg_split('/[\r\n,]+/', (string) ($datos['opciones'] ?? '')))->map(fn ($o) => trim($o))->filter()->unique()->values()->all();
        if ($tipo === 'seleccion' && count($opciones) < 2) {
            throw ValidationException::withMessages(['opciones' => 'Escribe al menos dos opciones, una por línea.']);
        }
        $datos['opciones'] = $tipo === 'seleccion' ? $opciones : null;

        return $datos;
    }
}
