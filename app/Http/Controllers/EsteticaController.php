<?php

namespace App\Http\Controllers;

use App\Domain\Catalogos\Modelos\Servicio;
use App\Domain\Consentimientos\Modelos\Consentimiento;
use App\Domain\Estetica\Modelos\SesionEstetica;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\Inventario\Acciones\MoverInventario;
use App\Domain\Inventario\Modelos\Lote;
use App\Http\Controllers\Concerns\RegistroDeAtencion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Estética facial: sin consentimiento no hay sesión, y sin lote no hay inyectable (2.16). */
class EsteticaController extends Controller
{
    use RegistroDeAtencion;

    public function show(Request $request, Atencion $atencion)
    {
        $this->auditar($request, $atencion, 'ver_estetica');
        $hoy = now(config('agendadent.zona_horaria'))->toDateString();

        return view('estetica.show', [
            'atencion' => $atencion, 'paciente' => $atencion->historiaClinica->paciente, 'editable' => $this->editable($request, $atencion),
            'sesiones' => SesionEstetica::with(['servicio', 'insumos.producto', 'insumos.lote'])->where('atencion_id', $atencion->id)->orderBy('id')->get(),
            'consentimientos' => Consentimiento::with('plantilla')->where('atencion_id', $atencion->id)->get(),
            'servicios' => Servicio::where('activo', true)->orderBy('nombre')->get(),
            'lotes' => Lote::with('producto')->where('sede_id', $atencion->sede_id)->where('cantidad_disponible', '>', 0)
                ->where(fn ($q) => $q->whereNull('vence_el')->orWhere('vence_el', '>=', $hoy))->orderBy('vence_el')->get(),
        ]);
    }

    public function registrar(Request $request, Atencion $atencion, MoverInventario $inventario)
    {
        $this->exigirEdicion($request, $atencion);
        $d = $request->validate([
            'servicio' => ['required', 'uuid'], 'consentimiento' => ['required', 'uuid'],
            'zona' => ['required', Rule::in(array_keys(SesionEstetica::ZONAS))],
            'tecnica' => ['nullable', 'max:120'], 'observaciones' => ['nullable', 'max:2000'],
            'insumos' => ['array'],
            'insumos.*.lote' => ['nullable', 'integer'],
            'insumos.*.cantidad' => ['nullable', 'required_with:insumos.*.lote', 'numeric', 'gt:0'],
            'insumos.*.unidad' => ['nullable', 'required_with:insumos.*.lote', Rule::in(['ui', 'ml'])],
        ], ['consentimiento.required' => 'Primero registra el consentimiento firmado en la atención: sin él no se registra la sesión.']);

        $consentimiento = Consentimiento::where('uuid', $d['consentimiento'])->where('atencion_id', $atencion->id)->first();
        $servicio = Servicio::where('uuid', $d['servicio'])->first();
        if (! $consentimiento || ! $servicio) {
            throw ValidationException::withMessages(['consentimiento' => 'El consentimiento debe estar registrado en esta misma atención.']);
        }

        DB::transaction(function () use ($d, $atencion, $consentimiento, $servicio, $inventario, $request) {
            $sesion = SesionEstetica::create([
                'atencion_id' => $atencion->id, 'paciente_id' => $atencion->historiaClinica->paciente_id, 'profesional_id' => $atencion->profesional_id,
                'servicio_id' => $servicio->id, 'consentimiento_id' => $consentimiento->id, 'zona' => $d['zona'], 'tecnica' => $d['tecnica'] ?? null, 'observaciones' => $d['observaciones'] ?? null,
            ]);
            foreach (collect($d['insumos'] ?? [])->filter(fn ($i) => filled($i['lote'] ?? null)) as $i) {
                $lote = Lote::whereKey($i['lote'])->where('sede_id', $atencion->sede_id)->lockForUpdate()->first();
                if (! $lote || ($lote->vence_el && $lote->vence_el->lt(now()->startOfDay()))) {
                    throw ValidationException::withMessages(['insumos' => 'El lote elegido no existe en esta sede o está vencido.']);
                }
                if ((float) $lote->cantidad_disponible < (float) $i['cantidad']) {
                    throw ValidationException::withMessages(['insumos' => "El lote {$lote->numero_lote} solo tiene {$lote->cantidad_disponible} disponibles."]);
                }
                // El descuento de stock y el registro van en la misma transacción (2.16).
                $mov = $inventario->mover($lote, 'salida', (float) $i['cantidad'], $request->user(), 'Sesión estética', $atencion->id);
                $sesion->insumos()->create(['producto_id' => $lote->producto_id, 'lote_id' => $lote->id, 'cantidad' => $i['cantidad'], 'unidad' => $i['unidad'], 'movimiento_inventario_id' => $mov->id]);
            }
        });

        return back()->with('exito', 'Sesión registrada y stock descontado.');
    }
}
