<?php

namespace App\Http\Controllers;

use App\Domain\Cobranza\Modelos\Cuota;
use App\Domain\Cobranza\Modelos\PlanTratamiento;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\Imagenes\Modelos\RegistroImagen;
use App\Domain\Ortodoncia\Modelos\Aparatologia;
use App\Domain\Ortodoncia\Modelos\CasoOrtodoncia;
use App\Domain\Ortodoncia\Modelos\ControlOrtodoncia;
use App\Domain\Ortodoncia\Modelos\ExtensionCaso;
use App\Domain\Ortodoncia\Modelos\FaseOrtodoncia;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Http\Controllers\Concerns\RegistroDeAtencion;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class OrtodonciaController extends Controller
{
    use RegistroDeAtencion;

    /** Casos abiertos de la clínica, con los que llevan más tiempo sin control primero. */
    public function index()
    {
        $casos = CasoOrtodoncia::with(['paciente', 'profesional', 'controles.atencion'])->whereIn('estado', CasoOrtodoncia::ABIERTOS)->get()
            ->map(function ($c) {
                $ultimo = $c->controles->last();
                $c->ultimo_control = $ultimo?->atencion?->creado_en;
                $c->proximo = $ultimo?->proximo_control_el;
                $c->dias_sin_control = (int) ($c->ultimo_control ?? $c->inicio_el)->diffInDays(now());

                return $c;
            })->sortByDesc('dias_sin_control');

        return view('ortodoncia.index', ['casos' => $casos, 'cerrados' => CasoOrtodoncia::whereNotIn('estado', CasoOrtodoncia::ABIERTOS)->count()]);
    }

    public function crear(Request $request, Paciente $paciente)
    {
        abort_unless($request->user()->profesional() && $request->user()->tienePermiso('registrar_atencion'), 403);
        $d = $request->validate([
            'tipo_aparatologia' => ['required', Rule::in(array_keys(CasoOrtodoncia::APARATOLOGIA))],
            'diagnostico_clase' => ['nullable', Rule::in(array_keys(CasoOrtodoncia::CLASES))],
            'objetivo' => ['nullable', 'max:3000'],
            'inicio_el' => ['required', 'date'],
            'duracion_estimada_meses' => ['required', 'integer', 'between:1,60'],
            'plan' => ['nullable', 'uuid'],
            'fases' => ['array'], 'fases.*' => [Rule::in(array_keys(CasoOrtodoncia::FASES))],
        ]);
        abort_if(CasoOrtodoncia::where('paciente_id', $paciente->id)->whereIn('estado', CasoOrtodoncia::ABIERTOS)->exists(), 409, 'El paciente ya tiene un caso de ortodoncia abierto.');

        $caso = DB::transaction(function () use ($d, $paciente, $request) {
            $inicio = Carbon::parse($d['inicio_el']);
            $caso = CasoOrtodoncia::create([
                'paciente_id' => $paciente->id, 'profesional_id' => $request->user()->id,
                'plan_id' => filled($d['plan'] ?? null) ? PlanTratamiento::where('uuid', $d['plan'])->value('id') : null,
                'tipo_aparatologia' => $d['tipo_aparatologia'], 'diagnostico_clase' => $d['diagnostico_clase'] ?? null, 'objetivo' => $d['objetivo'] ?? null,
                'inicio_el' => $inicio->toDateString(), 'duracion_estimada_meses' => $d['duracion_estimada_meses'],
                'fin_estimado_el' => $inicio->copy()->addMonthsNoOverflow($d['duracion_estimada_meses'])->toDateString(),
            ]);
            foreach (array_values($d['fases'] ?? array_keys(CasoOrtodoncia::FASES)) as $i => $f) {
                $caso->fases()->create(['orden' => $i + 1, 'nombre' => $f]);
            }

            return $caso;
        });

        return redirect()->route('ortodoncia.caso', $caso)->with('exito', 'Caso de ortodoncia abierto.');
    }

    public function caso(Request $request, CasoOrtodoncia $caso)
    {
        $caso->load(['paciente', 'profesional', 'fases', 'controles.atencion', 'controles.fase', 'aparatos', 'extensiones.usuario', 'imagenes']);
        app(\App\Domain\Auditoria\RegistrarAccesoClinico::class)->registrar($request->user(), $caso->paciente_id, 'ver_caso_ortodoncia', 'caso:'.$caso->uuid);

        return view('ortodoncia.caso', [
            'caso' => $caso, 'puedeGestionar' => $request->user()->profesional() && $request->user()->tienePermiso('registrar_atencion'),
            'recementados' => $caso->aparatos->where('motivo_retiro', 'descementado')->count(),
        ]);
    }

    public function estado(Request $request, CasoOrtodoncia $caso)
    {
        abort_unless($request->user()->profesional() && $request->user()->tienePermiso('registrar_atencion'), 403);
        $d = $request->validate([
            'estado' => ['required', Rule::in(['activo', 'retencion', 'finalizado', 'abandonado', 'derivado'])],
            'motivo_cierre' => ['nullable', 'required_if:estado,abandonado,derivado', 'max:2000'],
        ], ['motivo_cierre.required_if' => 'Indica el motivo del cierre.']);
        abort_unless($caso->estaAbierto(), 409, 'El caso ya está cerrado.');
        $caso->update($d + (in_array($d['estado'], ['finalizado', 'abandonado', 'derivado'], true) ? ['fin_real_el' => now(config('agendadent.zona_horaria'))->toDateString()] : []));

        return back()->with('exito', 'Estado del caso actualizado.');
    }

    /** La duración solo se extiende con decisión explícita y registro. */
    public function extender(Request $request, CasoOrtodoncia $caso)
    {
        abort_unless($request->user()->profesional() && $request->user()->tienePermiso('registrar_atencion'), 403);
        $d = $request->validate(['meses' => ['required', 'integer', 'between:1,24'], 'motivo' => ['required', 'max:2000']], ['motivo.required' => 'La extensión necesita un motivo.']);
        abort_unless($caso->estaAbierto(), 409);
        DB::transaction(function () use ($caso, $d, $request) {
            $nuevo = $caso->fin_estimado_el->copy()->addMonthsNoOverflow($d['meses']);
            ExtensionCaso::create(['caso_id' => $caso->id, 'meses' => $d['meses'], 'fin_anterior_el' => $caso->fin_estimado_el, 'fin_nuevo_el' => $nuevo, 'motivo' => $d['motivo'], 'usuario_id' => $request->user()->id]);
            $caso->update(['fin_estimado_el' => $nuevo, 'duracion_estimada_meses' => $caso->duracion_estimada_meses + $d['meses']]);
        });

        return back()->with('exito', "Caso extendido {$d['meses']} meses. Si hay plan de cuotas, revisa el plan con el paciente.");
    }

    public function fase(Request $request, CasoOrtodoncia $caso, FaseOrtodoncia $fase)
    {
        abort_unless($request->user()->profesional() && $fase->caso_id === $caso->id, 403);
        $hoy = now(config('agendadent.zona_horaria'))->toDateString();
        $fase->update($fase->estado === 'pendiente' ? ['estado' => 'en_curso', 'inicio_real_el' => $hoy] : ['estado' => 'completada', 'fin_real_el' => $hoy]);

        return back();
    }

    /** Pantalla del control dentro de una atención. */
    public function atencion(Request $request, Atencion $atencion)
    {
        $this->auditar($request, $atencion, 'ver_ortodoncia');
        $paciente = $atencion->historiaClinica->paciente;
        $caso = CasoOrtodoncia::with(['fases', 'controles', 'aparatos' => fn ($q) => $q->whereNull('retirado_en')])->where('paciente_id', $paciente->id)->whereIn('estado', CasoOrtodoncia::ABIERTOS)->first();
        $hoy = now(config('agendadent.zona_horaria'))->toDateString();
        $vencidas = Cuota::withSum('aplicaciones', 'monto')->whereIn('estado', ['pendiente', 'parcial', 'vencida'])->where('vence_el', '<', $hoy)
            ->whereHas('plan', fn ($q) => $q->whereIn('estado', PlanTratamiento::ACEPTADOS)->whereHas('historiaClinica', fn ($h) => $h->where('paciente_id', $paciente->id)))->get();

        return view('ortodoncia.atencion', [
            'atencion' => $atencion, 'paciente' => $paciente, 'caso' => $caso, 'editable' => $this->editable($request, $atencion),
            'control' => ControlOrtodoncia::where('atencion_id', $atencion->id)->first(),
            'deudaVencida' => round($vencidas->sum(fn ($c) => $c->saldo()), 2),
            'imagenes' => RegistroImagen::where('atencion_id', $atencion->id)->orderBy('id')->get(),
            'planes' => PlanTratamiento::whereIn('estado', PlanTratamiento::ACEPTADOS)->where('historia_clinica_id', $atencion->historia_clinica_id)->get(),
        ]);
    }

    public function control(Request $request, Atencion $atencion)
    {
        $this->exigirEdicion($request, $atencion);
        $caso = CasoOrtodoncia::where('paciente_id', $atencion->historiaClinica->paciente_id)->whereIn('estado', CasoOrtodoncia::ABIERTOS)->firstOrFail();
        $d = $request->validate([
            'fase_id' => ['nullable', 'integer'], 'arco_superior' => ['nullable', 'max:60'], 'arco_inferior' => ['nullable', 'max:60'],
            'elasticos' => ['nullable', 'max:120'], 'procedimientos' => ['nullable', 'max:3000'],
            'adherencia_paciente' => ['nullable', Rule::in(array_keys(ControlOrtodoncia::ADHERENCIA))],
            'proximo_control_el' => ['nullable', 'date', 'after:today'],
        ]);
        $fase = filled($d['fase_id'] ?? null) ? $caso->fases()->whereKey($d['fase_id'])->value('id') : null;
        $existente = ControlOrtodoncia::where('atencion_id', $atencion->id)->first();
        $datos = ['fase_id' => $fase] + collect($d)->except('fase_id')->all();
        $existente
            ? $existente->update($datos)
            : ControlOrtodoncia::create($datos + ['caso_id' => $caso->id, 'atencion_id' => $atencion->id, 'numero_control' => (int) $caso->controles()->max('numero_control') + 1]);
        if ($caso->estado === 'evaluacion') {
            $caso->update(['estado' => 'activo']);
        }

        return back()->with('exito', 'Control guardado. Al firmar la atención se programa el siguiente.');
    }

    public function instalar(Request $request, Atencion $atencion)
    {
        $this->exigirEdicion($request, $atencion);
        $caso = CasoOrtodoncia::where('paciente_id', $atencion->historiaClinica->paciente_id)->whereIn('estado', CasoOrtodoncia::ABIERTOS)->firstOrFail();
        $d = $request->validate([
            'dispositivo' => ['required', Rule::in(array_keys(Aparatologia::DISPOSITIVOS))],
            'piezas' => ['nullable', 'string', 'max:200'], 'marca' => ['nullable', 'max:80'], 'modelo' => ['nullable', 'max:80'],
        ]);
        $piezas = collect(preg_split('/[\s,;]+/', (string) ($d['piezas'] ?? ''), -1, PREG_SPLIT_NO_EMPTY))->map(fn ($p) => (int) $p)->unique();
        $validas = DB::table('catalogo_pieza_fdi')->whereIn('codigo', $piezas)->pluck('codigo');
        if ($piezas->diff($validas)->isNotEmpty()) {
            return back()->withErrors(['piezas' => 'Piezas no válidas: '.$piezas->diff($validas)->join(', ')]);
        }
        DB::transaction(function () use ($piezas, $caso, $d, $atencion) {
            foreach ($piezas->isEmpty() ? [null] : $piezas as $p) {
                Aparatologia::create(['caso_id' => $caso->id, 'pieza_fdi' => $p, 'dispositivo' => $d['dispositivo'], 'marca' => $d['marca'] ?? null, 'modelo' => $d['modelo'] ?? null, 'instalado_en' => now(), 'atencion_instalacion_id' => $atencion->id]);
            }
        });

        return back()->with('exito', 'Aparatología registrada.');
    }

    /** Retira un dispositivo; si es un recementado, crea la fila nueva y deja la anterior cerrada. */
    public function retirar(Request $request, Atencion $atencion, Aparatologia $aparato)
    {
        $this->exigirEdicion($request, $atencion);
        $d = $request->validate(['motivo_retiro' => ['required', Rule::in(array_keys(Aparatologia::MOTIVOS_RETIRO))], 'recementar' => ['nullable', 'boolean']]);
        abort_unless($aparato->retirado_en === null && CasoOrtodoncia::whereKey($aparato->caso_id)->value('paciente_id') === $atencion->historiaClinica->paciente_id, 422);
        DB::transaction(function () use ($aparato, $d, $atencion) {
            $aparato->update(['retirado_en' => now(), 'motivo_retiro' => $d['motivo_retiro'], 'atencion_retiro_id' => $atencion->id]);
            if (! empty($d['recementar'])) {
                Aparatologia::create($aparato->only('caso_id', 'pieza_fdi', 'dispositivo', 'marca', 'modelo') + ['instalado_en' => now(), 'atencion_instalacion_id' => $atencion->id]);
            }
        });

        return back()->with('exito', ! empty($d['recementar']) ? 'Recementado registrado.' : 'Dispositivo retirado.');
    }

    public function subirImagen(Request $request, Atencion $atencion)
    {
        $this->exigirEdicion($request, $atencion);
        $d = $request->validate([
            'imagen' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'tipo' => ['required', Rule::in(array_keys(RegistroImagen::TIPOS))],
            'etapa' => ['required', Rule::in(array_keys(RegistroImagen::ETAPAS))],
        ]);
        $pacienteId = $atencion->historiaClinica->paciente_id;
        $ruta = $request->file('imagen')->store('imagenes-clinicas/'.$atencion->empresa_id, 'local');
        RegistroImagen::create([
            'paciente_id' => $pacienteId, 'atencion_id' => $atencion->id,
            'caso_id' => CasoOrtodoncia::where('paciente_id', $pacienteId)->whereIn('estado', CasoOrtodoncia::ABIERTOS)->value('id'),
            'tipo' => $d['tipo'], 'etapa' => $d['etapa'], 'archivo_ruta' => $ruta, 'archivo_mime' => $request->file('imagen')->getMimeType(),
            'tomado_el' => now(), 'subido_por_id' => $request->user()->id,
        ]);

        return back()->with('exito', 'Imagen guardada.');
    }

    /** Las imágenes no tienen URL pública: se sirven aquí, con empresa verificada y acceso auditado. */
    public function imagen(Request $request, RegistroImagen $imagen)
    {
        app(\App\Domain\Auditoria\RegistrarAccesoClinico::class)->registrar($request->user(), $imagen->paciente_id, 'ver_imagen_clinica', 'imagen:'.$imagen->uuid);

        return Storage::disk('local')->response($imagen->archivo_ruta, null, ['Content-Type' => $imagen->archivo_mime, 'Cache-Control' => 'private, no-store']);
    }
}
