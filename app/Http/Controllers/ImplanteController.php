<?php

namespace App\Http\Controllers;

use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\Implantes\Modelos\ImplanteColocado;
use App\Domain\Implantes\Modelos\ImplanteControl;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Http\Controllers\Concerns\RegistroDeAtencion;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ImplanteController extends Controller
{
    use RegistroDeAtencion;

    /** Implantes colocados en esta atención y controles de los que el paciente ya tiene. */
    public function show(Request $request, Atencion $atencion)
    {
        $this->auditar($request, $atencion, 'ver_implantes');
        $paciente = $atencion->historiaClinica->paciente;

        return view('implantes.show', [
            'atencion' => $atencion, 'paciente' => $paciente, 'editable' => $this->editable($request, $atencion),
            'implantes' => ImplanteColocado::with(['controles', 'profesional', 'atencion'])->where('paciente_id', $paciente->id)->orderBy('pieza_fdi')->get(),
            'controlesAqui' => ImplanteControl::where('atencion_id', $atencion->id)->pluck('implante_id')->all(),
            'puedeEstado' => $request->user()->tienePermiso('registrar_atencion') && $request->user()->profesional(),
        ]);
    }

    public function colocar(Request $request, Atencion $atencion)
    {
        $this->exigirEdicion($request, $atencion);
        $d = $request->validate([
            'pieza_fdi' => ['required', 'integer', Rule::exists('catalogo_pieza_fdi', 'codigo')],
            'marca' => ['required', 'max:80'], 'sistema' => ['nullable', 'max:80'],
            'diametro_mm' => ['required', 'numeric', 'between:2,8'], 'longitud_mm' => ['required', 'numeric', 'between:4,25'],
            'lote' => ['required', 'max:60'],
            'torque_insercion_ncm' => ['nullable', 'integer', 'between:0,150'],
            'tipo_carga' => ['required', Rule::in(array_keys(ImplanteColocado::CARGAS))],
            'injerto_oseo' => ['nullable', 'boolean'], 'membrana' => ['nullable', 'boolean'],
        ], ['lote.required' => 'El lote es obligatorio: es lo que se consulta ante un retiro del fabricante.']);
        ImplanteColocado::create($d + [
            'paciente_id' => $atencion->historiaClinica->paciente_id, 'atencion_id' => $atencion->id, 'profesional_id' => $atencion->profesional_id,
            'colocado_el' => $atencion->creado_en->timezone(config('agendadent.zona_horaria'))->toDateString(),
            'injerto_oseo' => (bool) ($d['injerto_oseo'] ?? false), 'membrana' => (bool) ($d['membrana'] ?? false),
        ]);

        return back()->with('exito', 'Implante registrado en la pieza '.$d['pieza_fdi'].'.');
    }

    public function quitar(Request $request, Atencion $atencion, ImplanteColocado $implante)
    {
        $this->exigirEdicion($request, $atencion);
        abort_unless($implante->atencion_id === $atencion->id, 404);
        $implante->delete();

        return back();
    }

    public function control(Request $request, Atencion $atencion, ImplanteColocado $implante)
    {
        $this->exigirEdicion($request, $atencion);
        abort_unless($implante->paciente_id === $atencion->historiaClinica->paciente_id && $implante->atencion_id !== $atencion->id, 422);
        $d = $request->validate([
            'estabilidad' => ['required', Rule::in(array_keys(ImplanteControl::ESTABILIDAD))],
            'sangrado_perimplantario' => ['nullable', 'boolean'],
            'profundidad_sondaje_mm' => ['nullable', 'integer', 'between:0,15'],
            'observaciones' => ['nullable', 'max:2000'],
        ]);
        ImplanteControl::create($d + ['implante_id' => $implante->id, 'atencion_id' => $atencion->id, 'fecha' => now(config('agendadent.zona_horaria'))->toDateString(), 'sangrado_perimplantario' => (bool) ($d['sangrado_perimplantario'] ?? false)]);

        return back()->with('exito', 'Control del implante registrado.');
    }

    /** Avanza el estado: cargado, fallido o explantado. Lo colocado no cambia. */
    public function estado(Request $request, ImplanteColocado $implante)
    {
        abort_unless($request->user()->profesional(), 403);
        $d = $request->validate([
            'estado' => ['required', Rule::in(['cargado', 'fallido', 'explantado'])],
            'fecha' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$implante->colocado_el->toDateString()],
            'motivo_falla' => ['nullable', 'required_if:estado,fallido,explantado', 'max:2000'],
        ], ['motivo_falla.required_if' => 'Indica el motivo de la falla.']);
        abort_if(in_array($implante->estado, ['fallido', 'explantado'], true), 409, 'Este implante ya está cerrado.');
        $implante->update($d['estado'] === 'cargado'
            ? ['estado' => 'cargado', 'cargado_el' => $d['fecha']]
            : ['estado' => $d['estado'], 'falla_el' => $d['fecha'], 'motivo_falla' => $d['motivo_falla']]);

        return back()->with('exito', 'Estado del implante actualizado.');
    }

    /** Pasaporte del implante: lo que el paciente se lleva si cambia de clínica. */
    public function pasaporte(Request $request, Paciente $paciente)
    {
        $implantes = ImplanteColocado::with('profesional')->where('paciente_id', $paciente->id)->orderBy('colocado_el')->get();
        app(\App\Domain\Auditoria\RegistrarAccesoClinico::class)->registrar($request->user(), $paciente->id, 'ver_pasaporte_implante', 'paciente:'.$paciente->uuid);

        return view('implantes.pasaporte', ['paciente' => $paciente, 'implantes' => $implantes, 'empresa' => $request->user()->empresa]);
    }

    /** Consulta inversa: dado un lote, qué pacientes lo llevan (implantes e inyectables). */
    public function lotes(Request $request)
    {
        $lote = trim((string) $request->query('lote'));
        $implantes = $lote === '' ? collect() : ImplanteColocado::with(['paciente', 'profesional'])->where('lote', 'ilike', $lote)->orderBy('colocado_el')->get();
        $inyectables = $lote === '' ? collect() : \App\Domain\Estetica\Modelos\SesionEsteticaInsumo::with(['sesion.paciente', 'producto', 'lote'])
            ->whereHas('lote', fn ($q) => $q->where('numero_lote', 'ilike', $lote))->get();
        if ($lote !== '') {
            foreach ($implantes->pluck('paciente_id')->merge($inyectables->pluck('sesion.paciente_id'))->unique() as $pid) {
                app(\App\Domain\Auditoria\RegistrarAccesoClinico::class)->registrar($request->user(), $pid, 'consulta_lote', 'lote:'.$lote);
            }
        }

        return view('implantes.lotes', compact('lote', 'implantes', 'inyectables'));
    }
}
