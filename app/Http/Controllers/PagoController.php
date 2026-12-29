<?php

namespace App\Http\Controllers;

use App\Domain\Caja\Modelos\SesionCaja;
use App\Domain\Cobranza\Acciones\RegistrarPago;
use App\Domain\Cobranza\Modelos\Pago;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\SedeActiva;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PagoController extends Controller
{
    public function create(Paciente $paciente, RegistrarPago $registrar)
    {
        $cuotas = $registrar->cuotasPendientes($paciente);

        return view('pagos.form', [
            'paciente' => $paciente,
            'cuotas' => $cuotas,
            'deuda' => round($cuotas->sum(fn ($c) => $c->saldo()), 2),
            'caja' => SesionCaja::abiertaEnSede(SedeActiva::id()),
        ]);
    }

    public function store(Request $request, Paciente $paciente, RegistrarPago $registrar)
    {
        $datos = $request->validate([
            'monto' => ['required', 'numeric', 'min:0.01', 'max:999999'],
            'medio' => ['required', Rule::in(array_keys(Pago::MEDIOS))],
            'referencia' => ['nullable', 'max:100', Rule::requiredIf(fn () => in_array($request->input('medio'), ['tarjeta', 'transferencia', 'billetera']))],
        ], [
            'referencia.required' => 'Indica el número de operación.',
            'monto.min' => 'Ingresa un monto mayor a cero.',
            'required' => 'Este campo es obligatorio.',
        ]);

        $pago = $registrar->ejecutar($paciente, round((float) $datos['monto'], 2), $datos['medio'], $datos['referencia'] ?? null, $request->user());

        return redirect()->route('pagos.show', $pago)->with('exito', 'Pago registrado.');
    }

    public function show(Pago $pago)
    {
        $pago->load(['paciente', 'usuario', 'aplicaciones.cuota.plan']);

        return view('pagos.show', ['pago' => $pago, 'empresa' => auth()->user()->empresa, 'sede' => SedeActiva::obtener()]);
    }
}
