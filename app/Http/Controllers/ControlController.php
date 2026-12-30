<?php

namespace App\Http\Controllers;

use App\Domain\Catalogos\Modelos\Servicio;
use App\Domain\Controles\Acciones\GestionarControles;
use App\Domain\Controles\Modelos\ControlProgramado;
use App\Domain\Controles\Modelos\ReglaControl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Recordatorios de control: la lista de trabajo de recepción. No hay alta manual. */
class ControlController extends Controller
{
    public function index(Request $request)
    {
        $zona = config('agendadent.zona_horaria');
        $hoy = now($zona)->startOfDay();
        $general = ReglaControl::general();
        $ver = in_array($request->query('ver'), ['pendientes', 'agendados', 'descartados'], true) ? $request->query('ver') : 'pendientes';
        $base = ControlProgramado::with(['paciente', 'servicio', 'profesional', 'cita']);

        $abiertos = (clone $base)->whereIn('estado', ControlProgramado::ABIERTOS)->orderBy('vence_el')->get();
        $grupos = [
            'vencidos' => ['Vencidos', $abiertos->filter(fn ($c) => $c->vence_el->lt($hoy))],
            'proximos' => ["Vencen en los próximos {$general->dias_antelacion} días", $abiertos->filter(fn ($c) => $c->vence_el->gte($hoy) && $c->vence_el->lte($hoy->copy()->addDays($general->dias_antelacion)))],
            'despues' => ['Más adelante', $abiertos->filter(fn ($c) => $c->vence_el->gt($hoy->copy()->addDays($general->dias_antelacion)))],
        ];
        $lista = match ($ver) {
            'agendados' => (clone $base)->where('estado', 'agendado')->where('actualizado_en', '>=', $hoy->copy()->subDays(90)->utc())->orderByDesc('actualizado_en')->get(),
            'descartados' => (clone $base)->with('descartadoPor')->where('estado', 'descartado')->where('actualizado_en', '>=', $hoy->copy()->subDays(90)->utc())->orderByDesc('actualizado_en')->get(),
            default => null,
        };

        $puedeReglas = $request->user()->tienePermiso('gestionar_servicios');

        return view('controles.index', [
            'ver' => $ver, 'grupos' => $grupos, 'lista' => $lista, 'hoy' => $hoy, 'general' => $general,
            'conteo' => [
                'pendientes' => $abiertos->count(),
                'agendados' => ControlProgramado::where('estado', 'agendado')->where('actualizado_en', '>=', $hoy->copy()->subDays(90)->utc())->count(),
                'descartados' => ControlProgramado::where('estado', 'descartado')->where('actualizado_en', '>=', $hoy->copy()->subDays(90)->utc())->count(),
            ],
            'puedeReglas' => $puedeReglas,
            'servicios' => $puedeReglas ? Servicio::where('activo', true)->orderBy('nombre')->get() : collect(),
            'reglas' => $puedeReglas ? ReglaControl::whereNotNull('servicio_id')->where('activa', true)->pluck('meses_hasta_control', 'servicio_id') : collect(),
            'clinica' => $request->user()->empresa->nombre_comercial ?? $request->user()->empresa->razon_social,
        ]);
    }

    public function avisar(Request $request, ControlProgramado $control, GestionarControles $gestion)
    {
        $gestion->avisar($control);
        $nombre = $control->paciente->nombreCompleto();

        if ($request->input('canal') === 'whatsapp' && ($numero = self::whatsapp($control->paciente->telefono))) {
            $empresa = $request->user()->empresa;
            app(\App\Domain\Mensajeria\Acciones\EnviarMensaje::class)->registrarManual($control->paciente, 'control', $control->id, $request->user());
            $texto = 'Hola '.strtok($control->paciente->nombres, ' ').', te saludamos de '.($empresa->nombre_comercial ?? $empresa->razon_social)
                .'. Ya te toca tu control dental. ¿Te reservamos una cita? Responde a este mensaje con el día y la hora que prefieras.';

            return redirect()->away('https://wa.me/'.$numero.'?text='.rawurlencode($texto));
        }

        return back()->with('exito', "Aviso registrado para {$nombre}.");
    }

    public function descartar(Request $request, ControlProgramado $control, GestionarControles $gestion)
    {
        $datos = $request->validate([
            'motivo' => ['required', 'string', 'max:500'],
            'no_desea' => ['nullable', 'boolean'],
        ], ['motivo.required' => 'Indica por qué se descarta el control.']);
        $gestion->descartar($control, $datos['motivo'], $request->user(), (bool) ($datos['no_desea'] ?? false));

        return back()->with('exito', 'Control descartado.');
    }

    public function reglas(Request $request)
    {
        $datos = $request->validate([
            'general_meses' => ['required', 'integer', 'between:1,60'],
            'dias_antelacion' => ['required', 'integer', 'between:0,90'],
            'meses' => ['array'],
            'meses.*' => ['nullable', 'integer', 'between:1,60'],
        ], ['between' => 'Debe estar entre :min y :max.']);

        DB::transaction(function () use ($datos) {
            ReglaControl::general()->update(['meses_hasta_control' => $datos['general_meses'], 'dias_antelacion' => $datos['dias_antelacion']]);
            $servicios = Servicio::whereIn('uuid', array_keys($datos['meses'] ?? []))->pluck('id', 'uuid');
            foreach ($datos['meses'] ?? [] as $uuid => $meses) {
                if (! isset($servicios[$uuid])) {
                    continue;
                }
                $regla = ReglaControl::where('servicio_id', $servicios[$uuid])->first();
                if ($meses) {
                    $regla ? $regla->update(['meses_hasta_control' => $meses, 'activa' => true]) : ReglaControl::create(['servicio_id' => $servicios[$uuid], 'meses_hasta_control' => $meses]);
                } elseif ($regla) {
                    $regla->update(['activa' => false]);
                }
            }
        });

        return redirect()->route('controles.index', ['ver' => $request->query('ver')])->with('exito', 'Reglas de control guardadas. Aplican a las atenciones que se firmen desde ahora.');
    }

    /** Número en formato internacional para wa.me; los celulares peruanos tienen 9 dígitos y empiezan con 9. */
    public static function whatsapp(?string $telefono): ?string
    {
        $digitos = preg_replace('/\D/', '', (string) $telefono);
        if (strlen($digitos) === 9 && $digitos[0] === '9') {
            return '51'.$digitos;
        }

        return strlen($digitos) >= 11 ? $digitos : null;
    }
}
