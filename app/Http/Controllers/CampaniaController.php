<?php

namespace App\Http\Controllers;

use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Campanias\Acciones\ArmarCampania;
use App\Domain\Campanias\Modelos\Campania;
use App\Domain\Campanias\Modelos\CampaniaDestinatario;
use App\Domain\Mensajeria\Acciones\EnviarMensaje;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Campañas de reactivación con vista previa obligatoria (modelo-datos §9, Ley 29733). */
class CampaniaController extends Controller
{
    public function index()
    {
        $campanias = Campania::withCount([
            'destinatarios as total',
            'destinatarios as enviados' => fn ($q) => $q->whereIn('estado', ['enviado', 'respondio', 'agendo']),
            'destinatarios as agendaron' => fn ($q) => $q->where('estado', 'agendo'),
            'destinatarios as excluidos' => fn ($q) => $q->where('estado', 'excluido'),
        ])->orderByDesc('id')->get();

        return view('campanias.index', compact('campanias'));
    }

    public function create()
    {
        return view('campanias.form');
    }

    public function store(Request $request, ArmarCampania $armar)
    {
        $datos = $request->validate([
            'nombre' => ['required', 'max:120'],
            'tipo' => ['required', Rule::in(array_keys(Campania::TIPOS))],
            'canal' => ['required', Rule::in(['whatsapp', 'whatsapp_manual'])],
            'meses_sin_venir' => ['nullable', 'integer', 'min:1', 'max:120'],
            'plan_no_aceptado' => ['nullable', 'boolean'],
            'tratamiento_pendiente' => ['nullable', 'boolean'],
            'edad_min' => ['nullable', 'integer', 'min:0', 'max:120'],
            'edad_max' => ['nullable', 'integer', 'min:0', 'max:120', 'gte:edad_min'],
        ]);
        if (empty($datos['meses_sin_venir']) && ! $request->boolean('plan_no_aceptado') && ! $request->boolean('tratamiento_pendiente')) {
            return back()->withInput()->withErrors(['meses_sin_venir' => 'Elige al menos un criterio: meses sin venir, presupuesto sin aceptar o tratamiento pendiente.']);
        }
        $criterio = array_filter([
            'meses_sin_venir' => $datos['meses_sin_venir'] ?? null, 'plan_no_aceptado' => $request->boolean('plan_no_aceptado'),
            'tratamiento_pendiente' => $request->boolean('tratamiento_pendiente'), 'edad_min' => $datos['edad_min'] ?? null, 'edad_max' => $datos['edad_max'] ?? null,
        ]);
        $campania = Campania::create([
            'nombre' => $datos['nombre'], 'tipo' => $datos['tipo'], 'canal' => $datos['canal'], 'criterio' => $criterio,
            'plantilla_mensaje' => config('agendadent.whatsapp.plantillas.campania'), 'estado' => 'borrador', 'creada_por_id' => $request->user()->id,
        ]);
        $armar->armar($campania);

        return redirect()->route('campanias.show', $campania)->with('ok', 'Esta es la vista previa. Revisa la lista antes de enviar.');
    }

    public function show(Request $request, Campania $campania)
    {
        $this->sincronizarResultados($campania);
        $ver = $request->query('ver', 'todos');
        $destinatarios = $campania->destinatarios()->with('paciente', 'cita')
            ->when($ver !== 'todos', fn ($q) => $q->where('estado', $ver))->orderBy('id')->get();
        $conteo = $campania->destinatarios()->selectRaw('estado, COUNT(*) AS n')->groupBy('estado')->pluck('n', 'estado');
        $exclusiones = $campania->destinatarios()->where('estado', 'excluido')->selectRaw('motivo_exclusion, COUNT(*) AS n')->groupBy('motivo_exclusion')->pluck('n', 'motivo_exclusion');
        $empresa = $request->user()->empresa;

        return view('campanias.show', compact('campania', 'destinatarios', 'conteo', 'exclusiones', 'ver') + ['clinica' => $empresa->nombre_comercial ?? $empresa->razon_social]);
    }

    /** Si el paciente sacó cita después del mensaje (hasta 30 días), cuenta como que agendó. */
    private function sincronizarResultados(Campania $campania): void
    {
        if ($campania->estado === 'borrador') {
            return;
        }
        $abiertos = $campania->destinatarios()->whereIn('estado', ['enviado', 'respondio'])->whereNotNull('enviado_en')->get();
        foreach ($abiertos as $d) {
            $cita = Cita::where('paciente_id', $d->paciente_id)->where('creado_en', '>', $d->enviado_en)
                ->where('creado_en', '<=', $d->enviado_en->copy()->addDays(30))->where('estado', '<>', 'cancelada')->orderBy('creado_en')->first();
            if ($cita) {
                $d->update(['estado' => 'agendo', 'cita_id' => $cita->id]);
            }
        }
    }

    public function rearmar(Campania $campania, ArmarCampania $armar)
    {
        $armar->armar($campania);

        return back()->with('ok', 'Lista actualizada con los datos de hoy.');
    }

    public function excluir(Campania $campania, int $destinatario)
    {
        abort_unless($campania->estado === 'borrador', 409, 'La campaña ya se envió.');
        $campania->destinatarios()->whereKey($destinatario)->where('estado', 'pendiente')->update(['estado' => 'excluido', 'motivo_exclusion' => 'manual']);

        return back();
    }

    public function enviar(Request $request, Campania $campania, EnviarMensaje $enviar)
    {
        abort_unless($campania->estado === 'borrador', 409, 'La campaña ya se envió.');
        $pendientes = $campania->destinatarios()->with('paciente')->where('estado', 'pendiente')->get();
        abort_if($pendientes->isEmpty(), 409, 'No hay a quién enviar.');
        $clinica = $request->user()->empresa->nombre_comercial ?? $request->user()->empresa->razon_social;
        $enviados = 0;
        $omitidos = 0;

        DB::transaction(fn () => $campania->update(['estado' => 'enviada', 'enviada_en' => now()]));
        if ($campania->canal === 'whatsapp') {
            foreach ($pendientes as $d) {
                // Se vuelve a consultar la preferencia en el momento del envío, por si cambió.
                $m = $enviar->whatsapp($d->paciente, 'campania', $campania->id, $campania->plantilla_mensaje, [strtok($d->paciente->nombres, ' '), $clinica], $request->user());
                if (! $m) {
                    $d->update(['estado' => 'excluido', 'motivo_exclusion' => 'sin_consentimiento']);
                    $omitidos++;

                    continue;
                }
                $d->update(['estado' => $m->estado === 'fallido' ? 'fallido' : 'enviado', 'mensaje_id' => $m->id, 'enviado_en' => now()]);
                $enviados += $m->estado === 'fallido' ? 0 : 1;
            }
        }

        return back()->with('ok', $campania->canal === 'whatsapp'
            ? "Campaña enviada: {$enviados} mensaje(s)".($omitidos ? ", {$omitidos} omitido(s) porque retiraron su consentimiento" : '').'.'
            : 'Campaña lista. Envía cada mensaje desde tu WhatsApp y márcalo como enviado.');
    }

    /** Envío manual desde el WhatsApp de recepción, o registro de la respuesta. */
    public function marcar(Request $request, Campania $campania, int $destinatario, EnviarMensaje $enviar)
    {
        abort_unless($campania->estado === 'enviada', 409, 'La campaña no está en curso.');
        $estado = $request->validate(['estado' => ['required', Rule::in(['enviado', 'respondio'])]])['estado'];
        $d = $campania->destinatarios()->with('paciente')->whereKey($destinatario)->firstOrFail();
        if ($estado === 'enviado') {
            abort_unless($d->estado === 'pendiente', 409);
            abort_unless(\App\Domain\Controles\Modelos\PreferenciaContacto::aceptaCampanias($d->paciente_id), 409, 'El paciente retiró su consentimiento para campañas.');
            $enviar->registrarManual($d->paciente, 'campania', $campania->id, $request->user());
            $d->update(['estado' => 'enviado', 'enviado_en' => now()]);
        } else {
            abort_unless(in_array($d->estado, ['enviado', 'fallido'], true), 409);
            $d->update(['estado' => 'respondio']);
        }

        return back();
    }

    public function cerrar(Campania $campania)
    {
        abort_unless($campania->estado === 'enviada', 409);
        $campania->update(['estado' => 'cerrada']);

        return back()->with('ok', 'Campaña cerrada.');
    }
}
