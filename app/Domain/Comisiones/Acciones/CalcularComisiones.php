<?php

namespace App\Domain\Comisiones\Acciones;

use App\Domain\Cobranza\Modelos\PlanItem;
use App\Domain\Comisiones\Modelos\ComisionProfesional;
use App\Domain\Comisiones\Modelos\ReglaComision;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Calcula lo que corresponde a cada asociado. Nada se guarda hasta emitir la liquidación:
 * así el cálculo siempre usa los costos y pagos vigentes y lo ya liquidado no se repite.
 */
class CalcularComisiones
{
    /** De más específica a más general: profesional + servicio, profesional, servicio, general. */
    public function regla(PlanItem $item, int $profesionalId, Carbon $fecha): ?ReglaComision
    {
        $dia = $fecha->toDateString();

        return ReglaComision::where('vigente_desde', '<=', $dia)
            ->where(fn ($q) => $q->whereNull('vigente_hasta')->orWhere('vigente_hasta', '>=', $dia))
            ->where(fn ($q) => $q->whereNull('profesional_id')->orWhere('profesional_id', $profesionalId))
            ->where(fn ($q) => $q->whereNull('servicio_id')->orWhere('servicio_id', $item->procedimiento_id))
            ->orderByRaw('(profesional_id IS NOT NULL) DESC, (servicio_id IS NOT NULL) DESC, vigente_desde DESC, id DESC')
            ->first();
    }

    public function costoLaboratorio(PlanItem $item): float
    {
        return (float) DB::table('orden_laboratorio')->where('plan_item_id', $item->id)->where('estado', '<>', 'anulada')->sum('costo');
    }

    /** Insumos descontados en la atención, repartidos entre los tratamientos hechos en ella según su precio. */
    public function costoInsumos(PlanItem $item): float
    {
        // Lo descontado con la receta del procedimiento es de este ítem, sin prorrateo.
        $directo = (float) DB::table('movimiento_inventario as m')->join('lote as l', 'l.id', '=', 'm.lote_id')
            ->where('m.plan_item_id', $item->id)->where('m.tipo', 'salida')
            ->sum(DB::raw('m.cantidad * coalesce(l.costo_unitario, 0)'));
        if (! $item->atencion_id) {
            return round($directo, 2);
        }
        // Lo registrado a mano en la atención se reparte entre lo que se hizo en ella.
        $total = (float) DB::table('movimiento_inventario as m')->join('lote as l', 'l.id', '=', 'm.lote_id')
            ->where('m.atencion_id', $item->atencion_id)->whereNull('m.plan_item_id')->where('m.tipo', 'salida')
            ->sum(DB::raw('m.cantidad * coalesce(l.costo_unitario, 0)'));
        if ($total <= 0) {
            return round($directo, 2);
        }
        $hermanos = PlanItem::where('atencion_id', $item->atencion_id)->where('estado', 'ejecutado')->get();
        $suma = $hermanos->sum(fn ($i) => $i->subtotal());

        return round($directo + ($suma > 0 ? $total * $item->subtotal() / $suma : 0), 2);
    }

    public function fraccionCobrada(PlanItem $item, Carbon $hasta): float
    {
        $plan = $item->plan;
        $total = (float) $plan->monto_total;
        if ($total <= 0) {
            return 1.0;
        }
        $pagado = (float) DB::table('pago_aplicacion as a')->join('cuota as c', 'c.id', '=', 'a.cuota_id')->join('pago as p', 'p.id', '=', 'a.pago_id')
            ->where('c.plan_tratamiento_id', $plan->id)->where('p.recibido_en', '<=', $hasta->copy()->endOfDay()->utc())->sum('a.monto');

        return round(min(1, $pagado / $total), 4);
    }

    /** Una línea por tratamiento ejecutado con algo por liquidar hasta la fecha. */
    public function pendientes(Profesional $profesional, Carbon $hasta): Collection
    {
        $items = PlanItem::with('servicio', 'plan.historiaClinica.paciente')
            ->where('estado', 'ejecutado')->where('ejecutado_por_id', $profesional->id)
            ->where('ejecutado_en', '<=', $hasta->copy()->endOfDay()->utc())
            ->orderBy('ejecutado_en')->get();
        $liquidado = ComisionProfesional::whereIn('plan_item_id', $items->pluck('id'))
            ->whereHas('liquidacion', fn ($q) => $q->where('estado', '<>', 'anulada'))
            ->selectRaw('plan_item_id, SUM(monto_devengado) AS total')->groupBy('plan_item_id')->pluck('total', 'plan_item_id');

        return $items->map(function (PlanItem $item) use ($profesional, $hasta, $liquidado) {
            $linea = $this->linea($item, $profesional->id, $hasta);
            if (! $linea) {
                return ['item' => $item, 'regla' => null, 'pendiente' => 0];
            }
            $linea['ya_liquidado'] = (float) ($liquidado[$item->id] ?? 0);
            $linea['pendiente'] = round($linea['devengado'] - $linea['ya_liquidado'], 2);

            return $linea;
        })->filter(fn ($l) => ! $l['regla'] || $l['pendiente'] >= 0.01)->values();
    }

    /** Cálculo completo de un ítem: base, costos, comisión total y lo devengado según el cobro. */
    public function linea(PlanItem $item, int $profesionalId, Carbon $hasta): ?array
    {
        $regla = $this->regla($item, $profesionalId, Carbon::parse($item->ejecutado_en));
        if (! $regla) {
            return null;
        }
        $bruto = $item->subtotal();
        $lab = in_array($regla->base, ['neto_de_laboratorio', 'neto_total'], true) ? $this->costoLaboratorio($item) : 0.0;
        $insumos = in_array($regla->base, ['neto_de_insumos', 'neto_total'], true) ? $this->costoInsumos($item) : 0.0;
        $base = max(0, $bruto - $lab - $insumos);
        $total = $regla->modo === 'porcentaje' ? round($base * (float) $regla->valor / 100, 2) : round((float) $regla->valor * $item->cantidad, 2);
        $fraccion = $regla->devengue === 'al_cobrar' ? $this->fraccionCobrada($item, $hasta) : 1.0;

        return [
            'item' => $item, 'regla' => $regla, 'bruto' => $bruto, 'laboratorio' => $lab, 'insumos' => $insumos, 'base' => $base,
            'total' => $total, 'fraccion' => $fraccion, 'devengado' => round($total * $fraccion, 2),
        ];
    }
}
