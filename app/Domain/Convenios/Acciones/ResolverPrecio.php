<?php

namespace App\Domain\Convenios\Acciones;

use App\Domain\Catalogos\Modelos\Servicio;
use App\Domain\Convenios\Modelos\ListaPrecio;
use App\Domain\Pacientes\Modelos\Paciente;
use Illuminate\Support\Collection;

/**
 * Qué precio le corresponde a un paciente por cada procedimiento.
 *
 * Orden: lista del convenio vigente del paciente, luego la lista particular vigente,
 * luego el precio de lista del catálogo. El precio que se usa en el plan se congela
 * al aceptar junto con la lista que lo originó (2.22).
 */
class ResolverPrecio
{
    /** @return Collection<int, array{precio:string, lista_precio_id:?int, descuento_max:float, origen:string}> */
    public function paraPaciente(?Paciente $paciente, ?Collection $servicios = null): Collection
    {
        $hoy = now(config('agendadent.zona_horaria'))->toDateString();
        $servicios ??= Servicio::where('activo', true)->get();

        $listas = [];
        $convenio = $paciente?->convenio;
        if ($convenio && $convenio->vigenteEl($hoy) && $convenio->lista?->vigenteEl($hoy)) {
            $listas[] = [$convenio->lista, $convenio->nombre];
        }
        $particular = ListaPrecio::where('tipo', 'particular')->where('activa', true)->first();
        if ($particular?->vigenteEl($hoy)) {
            $listas[] = [$particular, $particular->nombre];
        }
        $precios = [];
        foreach ($listas as [$lista, $origen]) {
            foreach ($lista->items()->whereIn('servicio_id', $servicios->pluck('id'))->get() as $item) {
                $precios[$item->servicio_id] ??= [
                    'precio' => (string) $item->precio,
                    'lista_precio_id' => $lista->id,
                    'descuento_max' => (float) $item->descuento_max_porcentaje,
                    'origen' => $origen,
                ];
            }
        }

        return $servicios->mapWithKeys(fn (Servicio $s) => [$s->id => $precios[$s->id] ?? [
            'precio' => (string) $s->precio_lista, 'lista_precio_id' => null, 'descuento_max' => 100.0, 'origen' => 'Precio de catálogo',
        ]]);
    }
}
