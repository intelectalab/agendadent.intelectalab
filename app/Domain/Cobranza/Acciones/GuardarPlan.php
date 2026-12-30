<?php

namespace App\Domain\Cobranza\Acciones;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Catalogos\Modelos\PiezaFdi;
use App\Domain\Catalogos\Modelos\Servicio;
use App\Domain\Cobranza\Modelos\PlanTratamiento;
use App\Domain\HistoriaClinica\Modelos\HistoriaClinica;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Crea o edita un plan mientras está en borrador o presentado. */
class GuardarPlan
{
    /**
     * @param  array{titulo:string, observaciones:?string, vigente_hasta:?string, profesional_id:?int,
     *               items: list<array{servicio_id:int, pieza_fdi:?int, cantidad:int, precio_unitario:string}>}  $datos
     */
    public function crear(HistoriaClinica $historia, array $datos, Usuario $usuario): PlanTratamiento
    {
        return DB::transaction(function () use ($historia, $datos, $usuario) {
            $plan = PlanTratamiento::create([
                'historia_clinica_id' => $historia->id,
                'estado' => 'borrador',
                'version' => PlanTratamiento::where('historia_clinica_id', $historia->id)->max('version') + 1,
                'titulo' => $datos['titulo'],
                'observaciones' => $datos['observaciones'] ?? null,
                'vigente_hasta' => $datos['vigente_hasta'] ?? null,
                'profesional_responsable_id' => $datos['profesional_id'] ?? null,
                'creado_por_id' => $usuario->id,
            ]);
            $this->guardarItems($plan, $datos['items']);

            return $plan;
        });
    }

    public function actualizar(PlanTratamiento $plan, array $datos): PlanTratamiento
    {
        if (! $plan->esEditable()) {
            throw ValidationException::withMessages(['items' => 'Un plan aceptado tiene el precio congelado. Crea un plan nuevo.']);
        }

        return DB::transaction(function () use ($plan, $datos) {
            $plan->update([
                'titulo' => $datos['titulo'],
                'observaciones' => $datos['observaciones'] ?? null,
                'vigente_hasta' => $datos['vigente_hasta'] ?? null,
                'profesional_responsable_id' => $datos['profesional_id'] ?? null,
            ]);
            $plan->items()->delete();
            $this->guardarItems($plan, $datos['items']);

            return $plan;
        });
    }

    private function guardarItems(PlanTratamiento $plan, array $items): void
    {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'Agrega al menos un procedimiento.']);
        }
        foreach ($items as $i => $item) {
            $servicio = Servicio::findOrFail($item['servicio_id']);
            if ($servicio->requiere_pieza && empty($item['pieza_fdi'])) {
                throw ValidationException::withMessages(["items.$i.pieza_fdi" => "«{$servicio->nombre}» requiere indicar la pieza."]);
            }
            if (! empty($item['pieza_fdi']) && ! PiezaFdi::esValida((int) $item['pieza_fdi'])) {
                throw ValidationException::withMessages(["items.$i.pieza_fdi" => 'La pieza no existe en la numeración FDI.']);
            }
            $plan->items()->create([
                'procedimiento_id' => $servicio->id,
                'pieza_fdi' => $item['pieza_fdi'] ?: null,
                'cantidad' => $item['cantidad'],
                'precio_unitario' => $item['precio_unitario'],
                'lista_precio_id' => $item['lista_precio_id'] ?? null,
                'profesional_asignado_id' => $plan->profesional_responsable_id,
            ]);
        }
    }
}
