<?php

namespace App\Http\Controllers;

use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Caja\Modelos\SesionCaja;
use App\Domain\Cobranza\Modelos\Cuota;
use App\Domain\Cobranza\Modelos\Pago;
use App\Domain\Cobranza\Modelos\PlanTratamiento;
use App\Support\SedeActiva;
use Illuminate\Http\Request;

/** Resumen del día. Cada bloque aparece solo si el rol tiene el permiso. */
class InicioController extends Controller
{
    public function index(Request $request)
    {
        $u = $request->user();
        $zona = config('agendadent.zona_horaria');
        $desde = now($zona)->startOfDay()->utc();
        $hasta = now($zona)->endOfDay()->utc();
        $datos = ['usuario' => $u, 'zona' => $zona];

        if ($u->tienePermiso('ver_agenda')) {
            $citas = Cita::with(['paciente', 'profesional', 'sillon'])->whereBetween('inicia_en', [$desde, $hasta])->orderBy('inicia_en')->get();
            $miProfesional = $u->profesional();
            $datos['citas'] = $citas;
            $datos['misCitas'] = $miProfesional ? $citas->where('profesional_id', $miProfesional->id) : null;
            $datos['enEspera'] = $citas->where('estado', 'en_sala_espera');
            $datos['proximas'] = $citas->whereIn('estado', ['programada', 'confirmada', 'en_sala_espera', 'en_atencion'])->take(6);
            $datos['siguientes'] = Cita::with(['paciente', 'profesional'])->where('inicia_en', '>', $hasta)
                ->whereIn('estado', ['programada', 'confirmada'])->orderBy('inicia_en')->limit(5)->get();
        }

        if ($u->tienePermiso('ver_planes')) {
            $pagosHoy = Pago::whereBetween('recibido_en', [$desde, $hasta])->get();
            $datos['cobradoHoy'] = (float) $pagosHoy->sum('monto');
            $datos['pagosHoy'] = $pagosHoy->count();
            $vencidas = Cuota::withSum('aplicaciones', 'monto')
                ->whereIn('estado', ['pendiente', 'parcial'])
                ->where('vence_el', '<', now($zona)->toDateString())
                ->whereHas('plan', fn ($q) => $q->whereIn('estado', PlanTratamiento::ACEPTADOS))
                ->get();
            $datos['vencidoMonto'] = round($vencidas->sum(fn ($c) => $c->saldo()), 2);
            $datos['vencidoPacientes'] = $vencidas->load('plan.historiaClinica')->pluck('plan.historiaClinica.paciente_id')->unique()->count();
            $datos['planesPorAceptar'] = PlanTratamiento::with('historiaClinica.paciente')->whereIn('estado', ['borrador', 'presentado'])->latest('creado_en')->limit(5)->get();
        }

        if ($u->tienePermiso('abrir_cerrar_caja')) {
            $datos['caja'] = SesionCaja::abiertaEnSede(SedeActiva::id());
        }

        return view('inicio', $datos);
    }
}
