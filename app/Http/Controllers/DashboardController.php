<?php

namespace App\Http\Controllers;

use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Agenda\Modelos\Sillon;
use App\Domain\Caja\Modelos\ArqueoCaja;
use App\Domain\Caja\Modelos\SesionCaja;
use App\Domain\Cobranza\Modelos\Cuota;
use App\Domain\Cobranza\Modelos\Pago;
use App\Domain\Cobranza\Modelos\PagoAplicacion;
use App\Domain\Cobranza\Modelos\PlanTratamiento;
use App\Domain\Gastos\Modelos\Gasto;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\SedeActiva;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Dashboard gerencial: todo el tablero en una sola carga, con las variaciones contra
 * el periodo anterior calculadas aquí y la hora del cálculo visible.
 */
class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $zona = config('agendadent.zona_horaria');
        $ahora = now($zona);
        $mes = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('mes'))
            ? Carbon::createFromFormat('Y-m-d H:i:s', $request->query('mes').'-01 00:00:00', $zona)
            : $ahora->copy()->startOfMonth();
        $mes = $mes->startOfMonth();
        $anterior = $mes->copy()->subMonthNoOverflow();
        $sede = SedeActiva::obtener();

        $kpi = fn (Carbon $m) => $this->indicadores($m, $zona);
        $actual = $kpi($mes);
        $previo = $kpi($anterior);

        return view('dashboard.index', [
            'mes' => $mes, 'anterior' => $anterior, 'sede' => $sede,
            'actual' => $actual, 'previo' => $previo,
            'serie' => $this->serieAnual($mes, $zona),
            'ocupacion' => $this->ocupacion($mes, $zona, $sede?->id),
            'embudo' => $this->embudo($mes, $zona),
            'proyeccion' => $this->proyeccion($ahora),
            'asuntos' => $this->asuntos($ahora),
            'calculadoEn' => $ahora,
        ]);
    }

    private function rango(Carbon $mes): array
    {
        return [$mes->copy()->startOfMonth()->utc(), $mes->copy()->endOfMonth()->utc()];
    }

    private function indicadores(Carbon $mes, string $zona): array
    {
        [$desde, $hasta] = $this->rango($mes);
        $cobrado = (float) Pago::whereBetween('recibido_en', [$desde, $hasta])->sum('monto');
        $produccion = (float) PlanTratamiento::whereIn('estado', PlanTratamiento::ACEPTADOS)->whereBetween('aceptado_en', [$desde, $hasta])->sum('monto_total');
        $gastos = (float) Gasto::where('estado', '!=', 'anulado')->whereBetween('emitido_el', [$mes->toDateString(), $mes->copy()->endOfMonth()->toDateString()])->sum('total');
        $nuevos = Paciente::whereBetween('creado_en', [$desde, $hasta])->count();
        $citas = Cita::whereBetween('inicia_en', [$desde, $hasta])->whereIn('estado', ['atendida', 'no_asistio'])->pluck('estado');
        $atendidas = $citas->filter(fn ($e) => $e === 'atendida')->count();
        $ausentismo = $citas->count() ? round(100 * ($citas->count() - $atendidas) / $citas->count(), 1) : null;

        return compact('cobrado', 'produccion', 'gastos', 'nuevos', 'atendidas', 'ausentismo') + ['resultado' => round($cobrado - $gastos, 2)];
    }

    /** Producción (presupuestos aceptados) contra cobranza, 12 meses hasta el elegido. */
    private function serieAnual(Carbon $mes, string $zona): array
    {
        $inicio = $mes->copy()->subMonthsNoOverflow(11)->startOfMonth();
        [$desde] = $this->rango($inicio);
        [, $hasta] = $this->rango($mes);
        $clave = fn ($fecha) => Carbon::parse($fecha)->timezone($zona)->format('Y-m');

        $cobr = Pago::whereBetween('recibido_en', [$desde, $hasta])->get(['recibido_en', 'monto'])
            ->groupBy(fn ($p) => $clave($p->recibido_en))->map(fn ($g) => (float) $g->sum('monto'));
        $prod = PlanTratamiento::whereIn('estado', PlanTratamiento::ACEPTADOS)->whereBetween('aceptado_en', [$desde, $hasta])->get(['aceptado_en', 'monto_total'])
            ->groupBy(fn ($p) => $clave($p->aceptado_en))->map(fn ($g) => (float) $g->sum('monto_total'));

        $meses = [];
        for ($m = $inicio->copy(); $m->lte($mes); $m->addMonthNoOverflow()) {
            $k = $m->format('Y-m');
            $meses[] = ['clave' => $k, 'etiqueta' => ucfirst($m->locale('es')->isoFormat('MMM')), 'anio' => $m->format('Y'), 'produccion' => $prod[$k] ?? 0.0, 'cobranza' => $cobr[$k] ?? 0.0];
        }

        return $meses;
    }

    /** Ocupación de sillones por día y hora en las 4 semanas que terminan con el mes (o hoy). */
    private function ocupacion(Carbon $mes, string $zona, ?int $sedeId): array
    {
        $fin = $mes->copy()->endOfMonth()->min(now($zona)->endOfDay());
        $inicio = $fin->copy()->subDays(27)->startOfDay();
        $sillones = max(1, Sillon::where('activo', true)->when($sedeId, fn ($q) => $q->where('sede_id', $sedeId))->count());
        $hIni = config('agendadent.agenda.hora_inicio');
        $hFin = config('agendadent.agenda.hora_fin');

        $minutos = [];
        Cita::whereNotIn('estado', ['cancelada', 'no_asistio'])->when($sedeId, fn ($q) => $q->where('sede_id', $sedeId))
            ->whereBetween('inicia_en', [$inicio->copy()->utc(), $fin->copy()->utc()])->get(['inicia_en', 'termina_en'])
            ->each(function ($c) use (&$minutos, $zona) {
                $t = $c->inicia_en->copy()->timezone($zona);
                $f = $c->termina_en->copy()->timezone($zona);
                while ($t->lt($f)) {
                    $finHora = $t->copy()->startOfHour()->addHour()->min($f);
                    $minutos[$t->dayOfWeekIso][$t->hour] = ($minutos[$t->dayOfWeekIso][$t->hour] ?? 0) + $t->diffInMinutes($finHora);
                    $t = $finHora;
                }
            });

        $dias = [1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb'];
        $filas = [];
        foreach ($dias as $d => $nombre) {
            $veces = 0;
            for ($x = $inicio->copy(); $x->lte($fin); $x->addDay()) {
                $veces += $x->dayOfWeekIso === $d ? 1 : 0;
            }
            $celdas = [];
            for ($h = $hIni; $h < $hFin; $h++) {
                $disponible = $veces * $sillones * 60;
                $celdas[$h] = $disponible ? (int) round(100 * min(1, ($minutos[$d][$h] ?? 0) / $disponible)) : 0;
            }
            $filas[$nombre] = $celdas;
        }

        return ['filas' => $filas, 'horas' => range($hIni, $hFin - 1), 'desde' => $inicio, 'hasta' => $fin, 'sillones' => $sillones];
    }

    /** Embudo de presupuestos elaborados en los últimos 12 meses (sin anulados). */
    private function embudo(Carbon $mes, string $zona): array
    {
        [$desde] = $this->rango($mes->copy()->subMonthsNoOverflow(11));
        [, $hasta] = $this->rango($mes);
        $planes = PlanTratamiento::whereBetween('creado_en', [$desde, $hasta])->whereNotIn('estado', ['anulado'])->with('items')->get();
        $presentados = $planes;
        $aceptados = $planes->whereIn('estado', PlanTratamiento::ACEPTADOS);
        $pagadoPorPlan = PagoAplicacion::join('cuota', 'cuota.id', '=', 'pago_aplicacion.cuota_id')
            ->whereIn('cuota.plan_tratamiento_id', $aceptados->pluck('id'))
            ->groupBy('cuota.plan_tratamiento_id')->selectRaw('cuota.plan_tratamiento_id AS plan, SUM(pago_aplicacion.monto) AS pagado')
            ->pluck('pagado', 'plan');
        $cobrados = $aceptados->filter(fn ($p) => (float) ($pagadoPorPlan[$p->id] ?? 0) >= (float) $p->monto_total && $p->monto_total > 0);
        $valor = fn ($c) => (float) $c->sum(fn ($p) => $p->monto_total ?? $p->items->sum(fn ($i) => $i->precio_unitario * $i->cantidad));

        return [
            ['Elaborados', $presentados->count(), $valor($presentados)],
            ['Aceptados', $aceptados->count(), $valor($aceptados)],
            ['Cobrados por completo', $cobrados->count(), $valor($cobrados)],
        ];
    }

    /** Lo que debería entrar por cuotas, por semana, las próximas 8 semanas. */
    private function proyeccion(Carbon $ahora): array
    {
        $hoy = $ahora->copy()->startOfDay();
        $cuotas = Cuota::withSum('aplicaciones', 'monto')->whereIn('estado', ['pendiente', 'parcial', 'vencida'])
            ->whereHas('plan', fn ($q) => $q->whereIn('estado', PlanTratamiento::ACEPTADOS))->get();
        $vencido = round($cuotas->filter(fn ($c) => $c->vence_el->lt($hoy))->sum(fn ($c) => $c->saldo()), 2);
        $semanas = [];
        $lunes = $hoy->copy()->startOfWeek();
        for ($i = 0; $i < 8; $i++) {
            $de = $lunes->copy()->addWeeks($i);
            $a = $de->copy()->endOfWeek();
            $semanas[] = [
                'etiqueta' => $de->format('d/m'),
                'rango' => $de->format('d/m').' al '.$a->format('d/m'),
                'monto' => round($cuotas->filter(fn ($c) => $c->vence_el->gte($de->max($hoy)) && $c->vence_el->lte($a))->sum(fn ($c) => $c->saldo()), 2),
            ];
        }

        return ['vencido' => $vencido, 'semanas' => $semanas];
    }

    /** Señales que piden una decisión del dueño. */
    private function asuntos(Carbon $ahora): array
    {
        $hoy = $ahora->toDateString();
        $asuntos = [];

        $vencidas = Cuota::withSum('aplicaciones', 'monto')->whereIn('estado', ['pendiente', 'parcial', 'vencida'])->where('vence_el', '<', $hoy)
            ->whereHas('plan', fn ($q) => $q->whereIn('estado', PlanTratamiento::ACEPTADOS))->get();
        if ($vencidas->isNotEmpty()) {
            $asuntos[] = ['critico', 'Cuotas vencidas', $vencidas->count().($vencidas->count() === 1 ? ' cuota suma ' : ' cuotas suman ').soles($vencidas->sum(fn ($c) => $c->saldo())).'.', route('reportes.index')];
        }

        $sinAceptar = PlanTratamiento::whereIn('estado', ['borrador', 'presentado'])->where('creado_en', '<', $ahora->copy()->subDays(7)->utc())->count();
        if ($sinAceptar) {
            $asuntos[] = ['aviso', 'Presupuestos sin respuesta', "{$sinAceptar} presupuestos llevan más de 7 días sin aceptarse. Conviene llamar a esos pacientes.", null];
        }

        $controles = \App\Domain\Controles\Modelos\ControlProgramado::whereIn('estado', ['programado', 'avisado'])->where('vence_el', '<', $hoy)->count();
        if ($controles) {
            $asuntos[] = ['aviso', 'Controles vencidos sin agendar', "{$controles} pacientes ya debían volver a control. Son citas que la clínica deja de llenar.", route('controles.index')];
        }

        $descuadres = ArqueoCaja::join('sesion_caja', 'sesion_caja.id', '=', 'arqueo_caja.sesion_caja_id')
            ->where('sesion_caja.cerrada_en', '>=', $ahora->copy()->subDays(30)->utc())
            ->whereRaw('arqueo_caja.monto_contado <> arqueo_caja.monto_sistema')
            ->groupBy('sesion_caja.usuario_cierre_id')->selectRaw('sesion_caja.usuario_cierre_id AS usuario, COUNT(DISTINCT sesion_caja.id) AS veces')
            ->having(DB::raw('COUNT(DISTINCT sesion_caja.id)'), '>=', 2)->pluck('veces', 'usuario');
        foreach ($descuadres as $usuario => $veces) {
            $nombre = \App\Domain\Acceso\Modelos\Usuario::find($usuario)?->nombre;
            $asuntos[] = ['aviso', 'Descuadres de caja recurrentes', "{$nombre} cerró {$veces} cajas con diferencia en los últimos 30 días.", route('caja.historial')];
        }

        $inventario = InventarioController::resumen(SedeActiva::obtener()?->id);
        $bajos = $inventario->where('bajo_minimo', true);
        $vencidos = $inventario->where('vencido', '>', 0);
        if ($bajos->isNotEmpty()) {
            $asuntos[] = ['aviso', 'Insumos bajo el mínimo', $bajos->pluck('nombre')->take(3)->join(', ').($bajos->count() > 3 ? ' y '.($bajos->count() - 3).' más' : '').'.', null];
        }
        if ($vencidos->isNotEmpty()) {
            $asuntos[] = ['critico', 'Insumos vencidos en stock', $vencidos->pluck('nombre')->join(', ').'. Hay que descartarlos.', null];
        }

        $porPagar = Gasto::where('estado', 'registrado')->get();
        if ($porPagar->isNotEmpty()) {
            $asuntos[] = ['info', 'Gastos por pagar', $porPagar->count().($porPagar->count() === 1 ? ' gasto' : ' gastos').' por '.soles($porPagar->sum('total')).'.', route('gastos.index')];
        }

        return $asuntos;
    }
}
