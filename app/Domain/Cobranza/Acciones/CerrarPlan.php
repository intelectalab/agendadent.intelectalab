<?php

namespace App\Domain\Cobranza\Acciones;

use App\Domain\Cobranza\Modelos\PlanTratamiento;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Rechazo o anulación de un plan. Un plan con pagos aplicados no se anula. */
class CerrarPlan
{
    public function rechazar(PlanTratamiento $plan): void
    {
        abort_unless($plan->esEditable(), 409, 'Solo se rechaza un plan que aún no fue aceptado.');
        $plan->update(['estado' => 'rechazado']);
    }

    public function anular(PlanTratamiento $plan): void
    {
        if (in_array($plan->estado, ['anulado', 'rechazado', 'ejecutado'], true)) {
            throw new HttpException(409, 'Este plan ya está cerrado.');
        }
        if ($plan->pagado() > 0) {
            throw new HttpException(409, 'El plan tiene pagos aplicados y no se puede anular. Registra la devolución primero.');
        }
        DB::transaction(function () use ($plan) {
            $plan->cuotas()->update(['estado' => 'condonada']);
            $plan->update(['estado' => 'anulado']);
        });
    }
}
