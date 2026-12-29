<?php

namespace App\Domain\Odontograma\Acciones;

use App\Domain\Catalogos\Modelos\PiezaFdi;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\Odontograma\Modelos\CatalogoHallazgo;
use App\Domain\Odontograma\Modelos\Hallazgo;
use App\Domain\Odontograma\Modelos\Odontograma;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Odontograma por atención (docs/flujos-y-pantallas.md §3.5, docs/api.md §5).
 * - El primero de la historia es el inicial; los siguientes son evoluciones.
 * - Una evolución parte de una copia de la última versión firmada, así cada versión
 *   es completa y se puede comparar con la anterior.
 * - Firmado no admite cambios: lo garantiza la base de datos.
 */
class GestionarOdontograma
{
    /** Última versión firmada de la historia clínica. */
    public static function vigente(int $historiaId): ?Odontograma
    {
        return Odontograma::where('historia_clinica_id', $historiaId)->whereNotNull('firmado_en')
            ->orderByDesc('firmado_en')->orderByDesc('id')->first();
    }

    public function iniciar(Atencion $atencion, string $dentadura): Odontograma
    {
        abort_if($atencion->estaFirmada(), 409, 'La atención ya está firmada.');
        if (! array_key_exists($dentadura, Odontograma::DENTADURAS)) {
            throw ValidationException::withMessages(['dentadura' => 'Elige la dentición.']);
        }
        if ($existente = Odontograma::where('atencion_id', $atencion->id)->first()) {
            return $existente;
        }

        return DB::transaction(function () use ($atencion, $dentadura) {
            $previo = self::vigente($atencion->historia_clinica_id);
            if (! $previo && Odontograma::where('historia_clinica_id', $atencion->historia_clinica_id)->where('tipo', Odontograma::TIPO_INICIAL)->exists()) {
                throw new HttpException(409, 'Ya hay un odontograma inicial en borrador en otra atención de este paciente. Fírmalo primero.');
            }

            $nuevo = Odontograma::create([
                'historia_clinica_id' => $atencion->historia_clinica_id,
                'atencion_id' => $atencion->id,
                'tipo' => $previo ? Odontograma::TIPO_EVOLUCION : Odontograma::TIPO_INICIAL,
                'dentadura' => $dentadura,
                'odontograma_previo_id' => $previo?->id,
            ]);

            foreach ($previo?->hallazgos ?? [] as $h) {
                $nuevo->hallazgos()->create($h->only(['pieza_fdi', 'superficie', 'catalogo_hallazgo_id', 'posicion_recuadro', 'estado', 'especificaciones', 'observaciones']));
            }

            return $nuevo;
        });
    }

    public function cambiarDentadura(Odontograma $odontograma, string $dentadura): void
    {
        $this->exigirEditable($odontograma);
        if (! array_key_exists($dentadura, Odontograma::DENTADURAS)) {
            throw ValidationException::withMessages(['dentadura' => 'Elige la dentición.']);
        }
        $odontograma->update(['dentadura' => $dentadura]);
    }

    public function agregar(Odontograma $odontograma, array $datos): Hallazgo
    {
        $this->exigirEditable($odontograma);

        $pieza = (int) ($datos['pieza_fdi'] ?? 0);
        if (! PiezaFdi::esValida($pieza)) {
            throw ValidationException::withMessages(['pieza_fdi' => 'La pieza no existe en la numeración FDI.']);
        }
        $catalogo = CatalogoHallazgo::vigentes()->whereKey($datos['catalogo_hallazgo_id'] ?? 0)->first();
        if (! $catalogo) {
            throw ValidationException::withMessages(['catalogo_hallazgo_id' => 'Elige un hallazgo del catálogo.']);
        }
        $superficie = $catalogo->ambito === 'superficie' ? ($datos['superficie'] ?? null) : null;
        if ($catalogo->ambito === 'superficie' && ! array_key_exists((string) $superficie, Hallazgo::SUPERFICIES)) {
            throw ValidationException::withMessages(['superficie' => 'Este hallazgo se marca sobre una superficie de la pieza.']);
        }
        $estado = $datos['estado'] ?? null;
        if ($estado !== null && $estado !== '' && ! array_key_exists($estado, Hallazgo::ESTADOS)) {
            throw ValidationException::withMessages(['estado' => 'Estado no válido.']);
        }
        $recuadro = in_array(intdiv($pieza, 10), [1, 2, 5, 6], true) ? 'superior' : 'inferior';

        return $odontograma->hallazgos()->create([
            'pieza_fdi' => $pieza,
            'superficie' => $superficie,
            'catalogo_hallazgo_id' => $catalogo->id,
            'posicion_recuadro' => $recuadro,
            'estado' => $estado ?: null,
            'especificaciones' => filled($datos['especificaciones'] ?? null) ? mb_substr($datos['especificaciones'], 0, 255) : null,
            'observaciones' => $datos['observaciones'] ?? null ?: null,
        ]);
    }

    public function quitar(Hallazgo $hallazgo): void
    {
        $this->exigirEditable(Odontograma::findOrFail($hallazgo->odontograma_id));
        $hallazgo->delete();
    }

    public function firmar(Odontograma $odontograma): void
    {
        if ($odontograma->estaFirmado()) {
            return;
        }
        $odontograma->load('hallazgos');
        $canonica = json_encode([
            'version' => 'v0-provisional',
            'odontograma' => $odontograma->uuid,
            'historia_clinica_id' => $odontograma->historia_clinica_id,
            'tipo' => $odontograma->tipo,
            'dentadura' => $odontograma->dentadura,
            'previo' => $odontograma->odontograma_previo_id,
            'hallazgos' => $odontograma->hallazgos->map(fn ($h) => $h->only(['pieza_fdi', 'superficie', 'catalogo_hallazgo_id', 'posicion_recuadro', 'estado', 'especificaciones', 'observaciones']))->values(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $odontograma->update(['firmado_en' => now(), 'hash_contenido' => hash('sha256', $canonica)]);
    }

    /** Diferencias con la versión de la que parte: [agregados, quitados]. */
    public static function cambios(Odontograma $odontograma): array
    {
        if (! $odontograma->previo) {
            return [collect(), collect()];
        }
        $actual = $odontograma->hallazgos->keyBy(fn ($h) => $h->clave());
        $anterior = $odontograma->previo->hallazgos()->with('catalogo')->get()->keyBy(fn ($h) => $h->clave());

        return [$actual->diffKeys($anterior)->values(), $anterior->diffKeys($actual)->values()];
    }

    private function exigirEditable(Odontograma $odontograma): void
    {
        if ($odontograma->estaFirmado()) {
            throw new HttpException(409, 'El odontograma está firmado y no admite cambios.');
        }
    }
}
