<?php

namespace App\Domain\Cobranza\Acciones;

use App\Domain\Cobranza\Modelos\PlanTratamiento;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El paciente acepta el plan, completo o en parte. Desde aquí el precio queda
 * congelado (lo garantiza un trigger) y se generan las cuotas.
 */
class AceptarPlan
{
    /** @param list<int> $itemsAceptados ids de plan_item */
    public function ejecutar(PlanTratamiento $plan, array $itemsAceptados, int $numeroCuotas, CarbonImmutable $primerVencimiento): PlanTratamiento
    {
        if (! $plan->esEditable()) {
            throw ValidationException::withMessages(['items' => 'Este plan ya no se puede aceptar.']);
        }
        $plan->load('items');
        $aceptados = $plan->items->whereIn('id', $itemsAceptados);
        if ($aceptados->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Marca al menos un procedimiento aceptado.']);
        }

        $total = round($aceptados->sum(fn ($i) => $i->subtotal()), 2);
        if ($total <= 0 && $numeroCuotas > 0) {
            throw ValidationException::withMessages(['items' => 'El total aceptado es cero: no hay nada que cobrar.']);
        }

        return DB::transaction(function () use ($plan, $aceptados, $total, $numeroCuotas, $primerVencimiento) {
            // Los ítems se marcan antes de cambiar el estado del plan, mientras aún se pueden tocar.
            foreach ($plan->items as $item) {
                $item->update(['estado' => $aceptados->contains('id', $item->id) ? 'aceptado' : 'rechazado']);
            }
            $plan->update([
                'estado' => $aceptados->count() === $plan->items->count() ? 'aceptado_total' : 'aceptado_parcial',
                'aceptado_en' => now(),
                'monto_total' => $total,
            ]);

            if ($total > 0) {
                // Cuotas iguales en céntimos; la última absorbe el redondeo.
                $centimos = (int) round($total * 100);
                $base = intdiv($centimos, $numeroCuotas);
                for ($n = 1; $n <= $numeroCuotas; $n++) {
                    $monto = $n === $numeroCuotas ? $centimos - $base * ($numeroCuotas - 1) : $base;
                    $plan->cuotas()->create([
                        'numero' => $n,
                        'vence_el' => $primerVencimiento->addMonthsNoOverflow($n - 1)->toDateString(),
                        'monto' => $monto / 100,
                        'estado' => 'pendiente',
                    ]);
                }
            }

            // Las alternativas hermanas quedan descartadas, no borradas: lo ofrecido es parte del expediente.
            if ($plan->grupo_alternativas_id) {
                PlanTratamiento::where('grupo_alternativas_id', $plan->grupo_alternativas_id)
                    ->whereKeyNot($plan->id)->whereIn('estado', ['borrador', 'presentado'])
                    ->update(['estado' => 'descartada', 'descartada_en' => now(), 'descartada_por_id' => auth()->id()]);
            }

            return $plan->refresh();
        });
    }
}
