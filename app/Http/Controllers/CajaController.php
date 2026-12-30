<?php

namespace App\Http\Controllers;

use App\Domain\Caja\Acciones\OperarCaja;
use App\Domain\Caja\Modelos\SesionCaja;
use App\Domain\Cobranza\Modelos\Pago;
use App\Support\SedeActiva;
use Illuminate\Http\Request;

class CajaController extends Controller
{
    public function index()
    {
        $sede = SedeActiva::obtener();
        $sesion = SesionCaja::abiertaEnSede($sede?->id);
        $sesion?->load(['pagos.paciente', 'abiertaPor', 'gastos.categoria']);

        return view('caja.index', [
            'sede' => $sede,
            'sesion' => $sesion,
            'sistema' => $sesion?->montosSistema() ?? [],
            'medios' => Pago::MEDIOS,
        ]);
    }

    public function abrir(Request $request, OperarCaja $caja)
    {
        $datos = $request->validate(['monto_apertura' => ['required', 'numeric', 'min:0', 'max:999999']], ['required' => 'Indica el efectivo con el que abres.']);
        $caja->abrir(SedeActiva::id(), round((float) $datos['monto_apertura'], 2), $request->user());

        return redirect()->route('caja.index')->with('exito', 'Caja abierta.');
    }

    public function cerrar(Request $request, SesionCaja $sesion, OperarCaja $caja)
    {
        $datos = $request->validate([
            'contado' => ['required', 'array'],
            'contado.*' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'motivo' => ['nullable', 'max:1000'],
        ]);
        $contado = collect($datos['contado'])->only(array_keys(Pago::MEDIOS))->map(fn ($v) => round((float) $v, 2))->all();
        $caja->cerrar($sesion, $contado, $datos['motivo'] ?? null, $request->user());

        return redirect()->route('caja.sesiones.show', $sesion)->with('exito', 'Caja cerrada.');
    }

    public function historial()
    {
        $sesiones = SesionCaja::with(['arqueos', 'abiertaPor', 'cerradaPor', 'sede'])
            ->where('estado', 'cerrada')->orderByDesc('cerrada_en')->limit(100)->get();

        return view('caja.historial', compact('sesiones'));
    }

    public function show(SesionCaja $sesion)
    {
        $sesion->load(['arqueos', 'pagos.paciente', 'abiertaPor', 'cerradaPor', 'sede']);

        return view('caja.show', ['sesion' => $sesion, 'medios' => Pago::MEDIOS]);
    }
}
