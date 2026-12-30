<?php

namespace App\Http\Controllers;

use App\Domain\Esterilizacion\Modelos\Ciclo;
use App\Domain\Esterilizacion\Modelos\ControlEsterilizacion;
use App\Domain\Esterilizacion\Modelos\DocumentoRegulatorio;
use App\Domain\Esterilizacion\Modelos\Equipo;
use App\Domain\Esterilizacion\Modelos\Mantenimiento;
use App\Domain\Esterilizacion\Modelos\Paquete;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\SedeActiva;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Bitácora de esterilización, controles, equipos y documentos que vencen (modelo-datos §10). */
class EsterilizacionController extends Controller
{
    private function zona(): string
    {
        return config('agendadent.zona_horaria');
    }

    public function index()
    {
        $hoy = now($this->zona())->startOfDay();
        $equipos = Equipo::with('sede')->orderBy('nombre')->get();
        $ciclos = Ciclo::with('equipo', 'responsable')->withCount('paquetes')->orderByDesc('inicio_en')->limit(12)->get();
        $documentos = DocumentoRegulatorio::with('profesional', 'sede')->where('renovado', false)->orderBy('vence_el')->get();
        $paquetes = Paquete::where('estado', 'disponible')->get(['caduca_el']);

        $cifras = [
            'disponibles' => $paquetes->filter(fn ($p) => $p->caduca_el->gte($hoy))->count(),
            'por_caducar' => $paquetes->filter(fn ($p) => $p->caduca_el->gte($hoy) && $p->caduca_el->lte($hoy->copy()->addDays(7)))->count(),
            'caducados' => $paquetes->filter(fn ($p) => $p->caduca_el->lt($hoy))->count(),
            'ciclos_mes' => Ciclo::where('inicio_en', '>=', $hoy->copy()->startOfMonth()->utc())->where('resultado', '<>', 'anulado')->count(),
        ];
        $alertas = $equipos->where('activo', true)->flatMap(fn ($e) => array_map(fn ($a) => [$e, $a], $e->alertas()));
        $docAlertas = $documentos->filter(fn ($d) => in_array($d->estado(), ['vencido', 'por_vencer'], true));

        return view('esterilizacion.index', compact('equipos', 'ciclos', 'documentos', 'cifras', 'alertas', 'docAlertas'));
    }

    public function guardarEquipo(Request $request)
    {
        $datos = $request->validate([
            'nombre' => ['required', 'max:80'], 'marca' => ['nullable', 'max:60'], 'modelo' => ['nullable', 'max:60'], 'serie' => ['nullable', 'max:60'],
            'clase' => ['nullable', Rule::in(['B', 'N', 'S'])],
            'ultima_calibracion_en' => ['nullable', 'date'], 'proxima_calibracion_en' => ['nullable', 'date', 'after_or_equal:ultima_calibracion_en'],
            'frecuencia_biologico_dias' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);
        $datos['sede_id'] = SedeActiva::id() ?? abort(409, 'Elige una sede.');
        $equipo = Equipo::create($datos);

        return redirect()->route('esterilizacion.equipo', $equipo)->with('ok', 'Equipo registrado.');
    }

    public function equipo(Equipo $equipo)
    {
        $equipo->load(['mantenimientos.usuario', 'controles' => fn ($q) => $q->with('responsable', 'ciclo')->limit(40), 'ciclos' => fn ($q) => $q->with('responsable')->withCount('paquetes')->limit(40)]);

        return view('esterilizacion.equipo', compact('equipo'));
    }

    public function mantenimiento(Request $request, Equipo $equipo)
    {
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(Mantenimiento::TIPOS))],
            'realizado_el' => ['required', 'date', 'before_or_equal:today'],
            'proxima_el' => [Rule::requiredIf($request->input('tipo') === 'calibracion'), 'nullable', 'date', 'after:realizado_el'],
            'proveedor' => ['nullable', 'max:120'], 'certificado' => ['nullable', 'max:80'], 'detalle' => ['nullable', 'max:2000'],
        ], ['proxima_el.required' => 'Indica cuándo toca la próxima calibración.']);

        DB::transaction(function () use ($equipo, $datos, $request) {
            Mantenimiento::create($datos + ['equipo_id' => $equipo->id, 'usuario_id' => $request->user()->id]);
            if ($datos['tipo'] === 'calibracion') {
                $equipo->update(['ultima_calibracion_en' => $datos['realizado_el'], 'proxima_calibracion_en' => $datos['proxima_el']]);
            }
            if (in_array($datos['tipo'], ['reparacion', 'cambio'], true)) {
                $equipo->update(['requiere_biologico' => true]);
            }
        });

        return back()->with('ok', Mantenimiento::TIPOS[$datos['tipo']].' registrada.'.(in_array($datos['tipo'], ['reparacion', 'cambio'], true) ? ' Falta el control biológico del equipo.' : ''));
    }

    public function nuevoCiclo(Request $request)
    {
        $equipos = Equipo::where('activo', true)->orderBy('nombre')->get();
        abort_if($equipos->isEmpty(), 409, 'Primero registra un autoclave.');
        $equipo = $equipos->firstWhere('uuid', $request->query('equipo')) ?? $equipos->first();

        return view('esterilizacion.ciclo-form', compact('equipos', 'equipo'));
    }

    public function guardarCiclo(Request $request)
    {
        $datos = $request->validate([
            'equipo' => ['required', 'uuid'],
            'programa' => ['required', 'max:60'],
            'inicio_en' => ['required', 'date'],
            'fin_en' => ['nullable', 'date', 'after_or_equal:inicio_en'],
            'temperatura' => ['nullable', 'numeric', 'min:0', 'max:300'],
            'presion' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'duracion_min' => ['nullable', 'integer', 'min:1', 'max:600'],
            'tipo_instrumental' => ['nullable', 'max:120'],
            'resultado' => ['required', Rule::in(['conforme', 'no_conforme'])],
            'control_tipo' => ['nullable', Rule::in(array_keys(ControlEsterilizacion::TIPOS))],
            'control_resultado' => ['required_with:control_tipo', 'nullable', Rule::in(['conforme', 'no_conforme'])],
            'paquetes' => ['nullable', 'array', 'max:60'],
            'paquetes.*' => ['nullable', 'max:160'],
            'caduca_el' => [Rule::requiredIf(collect($request->input('paquetes', []))->filter()->isNotEmpty()), 'nullable', 'date', 'after:today'],
        ], ['caduca_el.required' => 'Indica hasta cuándo valen los paquetes.', 'caduca_el.after' => 'La caducidad debe ser posterior a hoy.']);

        $equipo = Equipo::where('uuid', $datos['equipo'])->firstOrFail();
        $zona = $this->zona();
        if (($datos['control_resultado'] ?? null) === 'no_conforme' && $datos['resultado'] === 'conforme') {
            throw ValidationException::withMessages(['resultado' => 'Si el control salió no conforme, el ciclo no puede ser conforme.']);
        }

        $ciclo = DB::transaction(function () use ($datos, $equipo, $zona, $request) {
            DB::select('SELECT id FROM equipo_esterilizacion WHERE id = ? FOR UPDATE', [$equipo->id]);
            $numero = (int) Ciclo::where('equipo_id', $equipo->id)->max('numero_ciclo') + 1;
            $ciclo = Ciclo::create([
                'equipo_id' => $equipo->id, 'numero_ciclo' => $numero, 'programa' => $datos['programa'],
                'inicio_en' => Carbon::parse($datos['inicio_en'], $zona)->utc(),
                'fin_en' => ! empty($datos['fin_en']) ? Carbon::parse($datos['fin_en'], $zona)->utc() : null,
                'temperatura' => $datos['temperatura'] ?? null, 'presion' => $datos['presion'] ?? null, 'duracion_min' => $datos['duracion_min'] ?? null,
                'tipo_instrumental' => $datos['tipo_instrumental'] ?? null, 'resultado' => $datos['resultado'], 'responsable_id' => $request->user()->id,
            ]);
            if (! empty($datos['control_tipo'])) {
                ControlEsterilizacion::create([
                    'ciclo_id' => $ciclo->id, 'equipo_id' => $equipo->id, 'tipo' => $datos['control_tipo'], 'resultado' => $datos['control_resultado'],
                    'realizado_en' => $ciclo->fin_en ?? $ciclo->inicio_en, 'responsable_id' => $request->user()->id,
                ]);
            }
            foreach (array_values(array_filter($datos['paquetes'] ?? [], fn ($p) => trim((string) $p) !== '')) as $i => $contenido) {
                Paquete::create([
                    'ciclo_id' => $ciclo->id, 'codigo' => sprintf('E%d-%05d-%02d', $equipo->id, $numero, $i + 1), 'contenido' => trim($contenido),
                    'esterilizado_en' => $ciclo->fin_en ?? $ciclo->inicio_en, 'caduca_el' => $datos['caduca_el'],
                    'estado' => $datos['resultado'] === 'conforme' ? 'disponible' : 'descartado',
                ]);
            }

            return $ciclo;
        });

        return redirect()->route('esterilizacion.ciclo', $ciclo)->with('ok', 'Ciclo '.$ciclo->numero_ciclo.' registrado'.($ciclo->resultado === 'no_conforme' ? '. Sus paquetes quedaron descartados.' : '.'));
    }

    public function ciclo(Ciclo $ciclo)
    {
        $ciclo->load('equipo', 'responsable', 'anuladoPor', 'controles.responsable', 'paquetes.atencion.historiaClinica.paciente', 'paquetes.usadoPor');

        return view('esterilizacion.ciclo', compact('ciclo'));
    }

    public function etiquetas(Ciclo $ciclo)
    {
        abort_if($ciclo->resultado !== 'conforme', 409, 'Solo se etiquetan paquetes de ciclos conformes.');
        $ciclo->load('equipo', 'responsable', 'paquetes');

        return view('esterilizacion.etiquetas', compact('ciclo'));
    }

    /** La corrección de un ciclo es anularlo: sus paquetes sin usar quedan descartados. */
    public function anular(Request $request, Ciclo $ciclo)
    {
        abort_if($ciclo->resultado === 'anulado', 409, 'El ciclo ya está anulado.');
        $datos = $request->validate(['motivo' => ['required', 'max:1000']], ['motivo.required' => 'Escribe por qué se anula.']);
        DB::transaction(function () use ($ciclo, $datos, $request) {
            $ciclo->update(['resultado' => 'anulado', 'motivo_anulacion' => $datos['motivo'], 'anulado_por_id' => $request->user()->id]);
            Paquete::where('ciclo_id', $ciclo->id)->where('estado', 'disponible')->update(['estado' => 'descartado', 'actualizado_en' => now()]);
        });
        $usados = Paquete::where('ciclo_id', $ciclo->id)->where('estado', 'usado')->count();

        return back()->with('ok', 'Ciclo anulado.'.($usados ? " Ojo: {$usados} paquete(s) ya se usaron; abajo están los pacientes." : ''));
    }

    public function guardarControl(Request $request)
    {
        $datos = $request->validate([
            'equipo' => ['required', 'uuid'],
            'ciclo' => ['nullable', 'uuid'],
            'tipo' => ['required', Rule::in(array_keys(ControlEsterilizacion::TIPOS))],
            'resultado' => ['required', Rule::in(['conforme', 'no_conforme'])],
            'realizado_en' => ['required', 'date'],
            'observaciones' => [Rule::requiredIf($request->input('resultado') === 'no_conforme'), 'nullable', 'max:2000'],
        ], ['observaciones.required' => 'Anota qué se observó y qué se hizo.']);
        $equipo = Equipo::where('uuid', $datos['equipo'])->firstOrFail();
        $ciclo = ! empty($datos['ciclo']) ? Ciclo::where('uuid', $datos['ciclo'])->where('equipo_id', $equipo->id)->firstOrFail() : null;

        DB::transaction(function () use ($datos, $equipo, $ciclo, $request) {
            ControlEsterilizacion::create([
                'ciclo_id' => $ciclo?->id, 'equipo_id' => $equipo->id, 'tipo' => $datos['tipo'], 'resultado' => $datos['resultado'],
                'realizado_en' => Carbon::parse($datos['realizado_en'], $this->zona())->utc(), 'responsable_id' => $request->user()->id,
                'observaciones' => $datos['observaciones'] ?? null,
            ]);
            if ($datos['tipo'] === 'biologico' && $datos['resultado'] === 'conforme' && $equipo->requiere_biologico) {
                $equipo->update(['requiere_biologico' => false]);
            }
        });

        $aviso = $datos['resultado'] === 'no_conforme'
            ? 'Control no conforme registrado. '.($ciclo && $ciclo->resultado !== 'anulado' ? 'Revisa si corresponde anular el ciclo '.$ciclo->numero_ciclo.'.' : 'Revisa el equipo antes de seguir.')
            : 'Control registrado.';

        return back()->with('ok', $aviso);
    }

    public function documentos()
    {
        return view('esterilizacion.documentos', [
            'documentos' => DocumentoRegulatorio::with('profesional', 'sede')->orderBy('renovado')->orderBy('vence_el')->get(),
            'profesionales' => Profesional::orderBy('nombres')->get(),
        ]);
    }

    public function guardarDocumento(Request $request)
    {
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(DocumentoRegulatorio::TIPOS))],
            'descripcion' => [Rule::requiredIf($request->input('tipo') === 'otro'), 'nullable', 'max:160'],
            'identificador' => ['nullable', 'max:80'],
            'emitido_el' => ['nullable', 'date'],
            'vence_el' => ['required', 'date', 'after_or_equal:emitido_el'],
            'dias_alerta' => ['required', 'integer', 'min:1', 'max:365'],
            'profesional' => ['nullable', 'uuid'],
            'de_sede' => ['nullable', 'boolean'],
            'archivo' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:8192'],
            'renueva' => ['nullable', 'uuid'],
        ]);
        $anterior = ! empty($datos['renueva']) ? DocumentoRegulatorio::where('uuid', $datos['renueva'])->where('renovado', false)->firstOrFail() : null;

        DB::transaction(function () use ($datos, $request, $anterior) {
            $doc = DocumentoRegulatorio::create([
                'tipo' => $datos['tipo'], 'descripcion' => $datos['descripcion'] ?? null, 'identificador' => $datos['identificador'] ?? null,
                'emitido_el' => $datos['emitido_el'] ?? null, 'vence_el' => $datos['vence_el'], 'dias_alerta' => $datos['dias_alerta'],
                'profesional_id' => ! empty($datos['profesional']) ? Profesional::where('uuid', $datos['profesional'])->value('id') : null,
                'sede_id' => $request->boolean('de_sede') ? SedeActiva::id() : null,
                'documento_ruta' => $request->file('archivo')?->store('regulatorio/'.$request->user()->empresa_id, 'local'),
            ]);
            $anterior?->update(['renovado' => true, 'renovado_por_id' => $doc->id]);
        });

        return redirect()->route('esterilizacion.documentos')->with('ok', $anterior ? 'Documento renovado.' : 'Documento registrado.');
    }

    public function archivoDocumento(DocumentoRegulatorio $documento)
    {
        abort_unless($documento->documento_ruta && Storage::disk('local')->exists($documento->documento_ruta), 404);

        return Storage::disk('local')->response($documento->documento_ruta);
    }

    /** Paciente → atención → paquete → ciclo → equipo → responsable, o al revés desde un código. */
    public function trazabilidad(Request $request)
    {
        $codigo = trim((string) $request->query('codigo'));
        $doc = trim((string) $request->query('paciente'));
        $paquetes = collect();
        $paciente = null;
        if ($codigo !== '') {
            $paquetes = Paquete::where('codigo', 'ilike', $codigo.'%')->limit(50)->get();
        } elseif ($doc !== '') {
            $paciente = Paciente::where('numero_documento', $doc)->first();
            if ($paciente) {
                $paquetes = Paquete::whereHas('atencion.historiaClinica', fn ($q) => $q->where('paciente_id', $paciente->id))->orderByDesc('usado_en')->limit(100)->get();
                app(\App\Domain\Auditoria\RegistrarAccesoClinico::class)->registrar($request->user(), $paciente->id, 'ver_trazabilidad_esterilizacion', 'paciente:'.$paciente->uuid);
            }
        }
        $paquetes->load('ciclo.equipo', 'ciclo.responsable', 'ciclo.controles', 'atencion.historiaClinica.paciente', 'atencion.profesional', 'usadoPor');

        return view('esterilizacion.trazabilidad', compact('paquetes', 'codigo', 'doc', 'paciente'));
    }

    /** Se registra en la atención qué paquete se abrió para ese paciente. */
    public function usarPaquete(Request $request, Atencion $atencion)
    {
        abort_unless($request->user()->tienePermiso('registrar_atencion') || $request->user()->tienePermiso('gestionar_esterilizacion'), 403);
        abort_if($atencion->estaFirmada(), 409, 'La atención ya está firmada.');
        $datos = $request->validate(['codigo' => ['required', 'max:40']], ['codigo.required' => 'Escanea o escribe el código de la etiqueta.']);
        $paquete = Paquete::with('ciclo')->where('codigo', strtoupper(trim($datos['codigo'])))->first();

        $error = match (true) {
            ! $paquete => 'No hay un paquete con ese código.',
            $paquete->estado === 'usado' => 'Ese paquete ya se usó.',
            $paquete->estado === 'descartado' || $paquete->ciclo->resultado !== 'conforme' => 'Ese paquete está descartado: su ciclo no fue conforme. No lo uses.',
            $paquete->estadoVisible() === 'vencido' => 'Ese paquete caducó el '.$paquete->caduca_el->format('d/m/Y').'. Hay que reesterilizarlo.',
            default => null,
        };
        if ($error) {
            throw ValidationException::withMessages(['codigo' => $error]);
        }
        try {
            $paquete->update(['estado' => 'usado', 'usado_en_atencion_id' => $atencion->id, 'usado_en' => now(), 'usado_por_id' => $request->user()->id]);
        } catch (QueryException $e) {
            throw ValidationException::withMessages(['codigo' => 'Ese paquete ya no se puede usar.']);
        }

        return back()->with('ok', 'Paquete '.$paquete->codigo.' registrado en la atención.');
    }
}
