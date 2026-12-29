<?php

namespace App\Http\Controllers;

use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Cobranza\Modelos\Cuota;
use App\Domain\Cobranza\Modelos\Pago;
use App\Domain\Cobranza\Modelos\PlanItem;
use App\Domain\Cobranza\Modelos\PlanTratamiento;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Reportes de producción, cobranza y asistencia. Solo cifras: sin contenido clínico. */
class ReporteController extends Controller
{
    public function index(Request $request)
    {
        [$desde, $hasta, $d, $h] = $this->rango($request);
        $zona = config('agendadent.zona_horaria');

        $pagos = Pago::whereBetween('recibido_en', [$desde, $hasta])->get();
        $porMedio = $pagos->groupBy('medio')->map(fn ($g) => (float) $g->sum('monto'))->sortDesc();
        $porDia = $pagos->groupBy(fn ($p) => $p->recibido_en->timezone($zona)->format('Y-m-d'))->map(fn ($g) => (float) $g->sum('monto'))->sortKeys();

        $planes = PlanTratamiento::whereIn('estado', PlanTratamiento::ACEPTADOS)->whereBetween('aceptado_en', [$desde, $hasta])->get();
        $presentados = PlanTratamiento::whereBetween('creado_en', [$desde, $hasta])->whereNotIn('estado', ['anulado'])->count();

        $servicios = PlanItem::with('servicio')->where('estado', '!=', 'rechazado')
            ->whereIn('plan_tratamiento_id', $planes->pluck('id'))->get()
            ->groupBy('procedimiento_id')
            ->map(fn ($g) => ['nombre' => $g->first()->servicio->nombre, 'cantidad' => $g->sum('cantidad'), 'monto' => $g->sum(fn ($i) => $i->subtotal())])
            ->sortByDesc('monto')->take(8);

        $atenciones = Atencion::with('profesional')->whereNotNull('firmada_en')->whereBetween('firmada_en', [$desde, $hasta])->get()
            ->groupBy('profesional_id')->map(fn ($g) => ['nombre' => $g->first()->profesional->nombreCompleto(), 'cantidad' => $g->count()])
            ->sortByDesc('cantidad');

        $citas = Cita::whereBetween('inicia_en', [$desde, $hasta])->get();
        $cerradas = $citas->whereIn('estado', ['atendida', 'no_asistio']);
        $asistencia = $cerradas->count() > 0 ? round(100 * $cerradas->where('estado', 'atendida')->count() / $cerradas->count()) : null;

        $pendientes = Cuota::withSum('aplicaciones', 'monto')->whereIn('estado', ['pendiente', 'parcial'])
            ->whereHas('plan', fn ($q) => $q->whereIn('estado', PlanTratamiento::ACEPTADOS))->get();
        $hoy = now($zona)->toDateString();

        return view('reportes.index', [
            'desde' => $d, 'hasta' => $h,
            'cobrado' => (float) $pagos->sum('monto'), 'numPagos' => $pagos->count(),
            'porMedio' => $porMedio, 'porDia' => $porDia,
            'aceptado' => (float) $planes->sum('monto_total'), 'numAceptados' => $planes->count(), 'presentados' => $presentados,
            'servicios' => $servicios, 'atenciones' => $atenciones,
            'citasPorEstado' => $citas->countBy('estado'), 'totalCitas' => $citas->count(), 'asistencia' => $asistencia,
            'porCobrar' => round($pendientes->sum(fn ($c) => $c->saldo()), 2),
            'vencido' => round($pendientes->filter(fn ($c) => $c->vence_el->toDateString() < $hoy)->sum(fn ($c) => $c->saldo()), 2),
        ]);
    }

    public function pagosCsv(Request $request): StreamedResponse
    {
        [$desde, $hasta, $d, $h] = $this->rango($request);
        $pagos = Pago::with(['paciente', 'usuario'])->whereBetween('recibido_en', [$desde, $hasta])->orderBy('recibido_en')->get();

        return response()->streamDownload(function () use ($pagos) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF"); // BOM para que Excel lea las tildes.
            fputcsv($f, ['Constancia', 'Fecha', 'Paciente', 'Documento', 'Medio', 'Referencia', 'Monto', 'Recibido por'], ';');
            foreach ($pagos as $p) {
                fputcsv($f, [$p->numeroFormateado(), hora_local($p->recibido_en), $p->paciente->nombreCompleto(), $p->paciente->numero_documento,
                    \App\Domain\Cobranza\Modelos\Pago::MEDIOS[$p->medio], $p->referencia, number_format((float) $p->monto, 2, '.', ''), $p->usuario->nombre], ';');
            }
            fclose($f);
        }, "pagos-{$d}-a-{$h}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{0: Carbon, 1: Carbon, 2: string, 3: string} */
    private function rango(Request $request): array
    {
        $zona = config('agendadent.zona_horaria');
        $leer = function (?string $v, Carbon $defecto) use ($zona) {
            try {
                return $v ? Carbon::createFromFormat('Y-m-d', $v, $zona) : $defecto;
            } catch (\Throwable) {
                return $defecto;
            }
        };
        $desde = $leer($request->query('desde'), now($zona)->startOfMonth())->startOfDay();
        $hasta = $leer($request->query('hasta'), now($zona))->endOfDay();
        if ($hasta->lessThan($desde)) {
            [$desde, $hasta] = [$hasta->copy()->startOfDay(), $desde->copy()->endOfDay()];
        }

        return [$desde->copy()->utc(), $hasta->copy()->utc(), $desde->format('Y-m-d'), $hasta->format('Y-m-d')];
    }
}
