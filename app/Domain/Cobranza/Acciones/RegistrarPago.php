<?php

namespace App\Domain\Cobranza\Acciones;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Caja\Modelos\SesionCaja;
use App\Domain\Cobranza\Modelos\Cuota;
use App\Domain\Cobranza\Modelos\Pago;
use App\Domain\Cobranza\Modelos\PlanTratamiento;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\SedeActiva;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registra un pago y lo aplica a las cuotas pendientes del paciente, de la más
 * antigua a la más nueva. El saldo de cada cuota se deriva de sus aplicaciones (2.7).
 */
class RegistrarPago
{
    public function ejecutar(Paciente $paciente, float $monto, string $medio, ?string $referencia, Usuario $usuario): Pago
    {
        $sedeId = SedeActiva::id();

        return DB::transaction(function () use ($paciente, $monto, $medio, $referencia, $usuario, $sedeId) {
            app(\App\Domain\Acceso\Acciones\ControlarCuota::class)->consumir($usuario, 'registros_caja');
            $cuotas = $this->cuotasPendientes($paciente, bloquear: true);
            $saldo = round($cuotas->sum(fn (Cuota $c) => $c->saldo()), 2);

            if ($saldo <= 0) {
                throw ValidationException::withMessages(['monto' => 'El paciente no tiene cuotas pendientes.']);
            }
            if ($monto > $saldo) {
                // DECISIÓN ABIERTA: saldo a favor / anticipos. Hasta definirlo, no se recibe más que la deuda.
                throw ValidationException::withMessages(['monto' => 'El monto supera la deuda pendiente de S/ '.number_format($saldo, 2).'.']);
            }

            $caja = SesionCaja::abiertaEnSede($sedeId);
            if ($medio === 'efectivo' && ! $caja) {
                throw ValidationException::withMessages(['medio' => 'Para recibir efectivo, primero abre la caja.']);
            }

            // Numeración correlativa por empresa, sin huecos por concurrencia.
            DB::select("SELECT pg_advisory_xact_lock(hashtext('constancia_pago'), ?)", [$paciente->empresa_id]);
            $numero = (int) Pago::max('numero_constancia') + 1;

            $pago = Pago::create([
                'sede_id' => $sedeId,
                'paciente_id' => $paciente->id,
                'sesion_caja_id' => $caja?->id,
                'medio' => $medio,
                'monto' => $monto,
                'recibido_en' => now(),
                'usuario_id' => $usuario->id,
                'referencia' => $referencia,
                'numero_constancia' => $numero,
            ]);

            $restante = (int) round($monto * 100);
            foreach ($cuotas as $cuota) {
                if ($restante <= 0) {
                    break;
                }
                $saldoCuota = (int) round($cuota->saldo() * 100);
                $aplicar = min($restante, $saldoCuota);
                if ($aplicar <= 0) {
                    continue;
                }
                $pago->aplicaciones()->create(['cuota_id' => $cuota->id, 'monto' => $aplicar / 100]);
                $restante -= $aplicar;
                $cuota->update(['estado' => $saldoCuota === $aplicar ? 'pagada' : 'parcial']);
            }

            return $pago;
        });
    }

    /** @return Collection<int, Cuota> */
    public function cuotasPendientes(Paciente $paciente, bool $bloquear = false): Collection
    {
        $planes = PlanTratamiento::whereIn('estado', PlanTratamiento::ACEPTADOS)
            ->whereHas('historiaClinica', fn ($q) => $q->where('paciente_id', $paciente->id))
            ->select('id');

        return Cuota::with('plan')->withSum('aplicaciones', 'monto')
            ->whereIn('plan_tratamiento_id', $planes)
            ->whereIn('estado', ['pendiente', 'parcial', 'vencida'])
            ->orderBy('vence_el')->orderBy('plan_tratamiento_id')->orderBy('numero')
            ->when($bloquear, fn ($q) => $q->lockForUpdate())
            ->get();
    }
}
