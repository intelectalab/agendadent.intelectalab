<?php

namespace App\Domain\HistoriaClinica;

use App\Domain\HistoriaClinica\Modelos\Atencion;

/**
 * CLAUDE.md 2.5: se firma una representación canónica y estable del acto, no un PDF.
 *
 * DECISIÓN ABIERTA (vacío documental): el formato de la representación canónica no
 * está definido. Esta versión "v0-provisional" usa JSON con claves ordenadas y sin
 * espacios. Antes de firmar actos reales hay que fijar el formato, porque es lo que
 * permite verificar una firma dentro de 20 años.
 */
class RepresentacionCanonica
{
    public const VERSION = 'v0-provisional';

    public static function de(Atencion $atencion): string
    {
        $datos = [
            'version' => self::VERSION,
            'atencion' => $atencion->uuid,
            'empresa_id' => $atencion->empresa_id,
            'historia_clinica_id' => $atencion->historia_clinica_id,
            'profesional_id' => $atencion->profesional_id,
            'tipo' => $atencion->tipo,
            'motivo_consulta' => $atencion->motivo_consulta,
            'anamnesis' => $atencion->anamnesis,
            'examen_estomatologico' => $atencion->examen_estomatologico,
            'plan_terapeutico' => $atencion->plan_terapeutico,
            'corrige_atencion' => $atencion->corrige_atencion_id,
        ];

        return json_encode(self::ordenar($datos), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function deReceta(\App\Domain\Recetas\Modelos\Receta $receta): string
    {
        $datos = [
            'version' => self::VERSION,
            'receta' => $receta->uuid,
            'empresa_id' => $receta->empresa_id,
            'atencion_id' => $receta->atencion_id,
            'profesional_id' => $receta->profesional_id,
            'indicaciones_generales' => $receta->indicaciones_generales,
            'items' => $receta->items->map(fn ($i) => [
                'denominacion' => $i->denominacion_libre, 'dosis' => $i->dosis, 'frecuencia' => $i->frecuencia,
                'duracion' => $i->duracion, 'indicaciones' => $i->indicaciones,
            ])->values()->all(),
        ];

        return json_encode(self::ordenar($datos), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function ordenar(mixed $valor): mixed
    {
        if (! is_array($valor)) {
            return $valor;
        }
        ksort($valor);

        return array_map([self::class, 'ordenar'], $valor);
    }
}
