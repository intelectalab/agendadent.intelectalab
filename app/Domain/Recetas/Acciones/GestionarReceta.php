<?php

namespace App\Domain\Recetas\Acciones;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\HistoriaClinica\RepresentacionCanonica;
use App\Domain\Recetas\Modelos\Receta;
use App\Integrations\FirmaDigital\FirmaDigital;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Receta en borrador, edición y firma. Firmada, la base de datos la vuelve inmutable. */
class GestionarReceta
{
    public function __construct(private FirmaDigital $firma) {}

    /** @param array{indicaciones_generales:?string, items:list<array{denominacion:string,dosis:string,frecuencia:string,duracion:string,indicaciones:?string}>} $datos */
    public function crear(Atencion $atencion, Usuario $usuario, array $datos): Receta
    {
        $profesional = $this->profesionalQueFirma($usuario);

        return DB::transaction(function () use ($atencion, $profesional, $datos) {
            $receta = Receta::create([
                'atencion_id' => $atencion->id,
                'profesional_id' => $profesional->id,
                'indicaciones_generales' => $datos['indicaciones_generales'] ?? null,
            ]);
            $this->guardarItems($receta, $datos['items']);

            return $receta;
        });
    }

    public function actualizar(Receta $receta, Usuario $usuario, array $datos): Receta
    {
        $this->exigirAutorYBorrador($receta, $usuario);

        return DB::transaction(function () use ($receta, $datos) {
            $receta->update(['indicaciones_generales' => $datos['indicaciones_generales'] ?? null]);
            $receta->items()->delete();
            $this->guardarItems($receta, $datos['items']);

            return $receta;
        });
    }

    public function firmar(Receta $receta, Usuario $usuario): Receta
    {
        $profesional = $this->exigirAutorYBorrador($receta, $usuario);
        if (blank($profesional->numero_colegiatura)) {
            throw new HttpException(422, 'El profesional no tiene número de colegiatura y no puede firmar.');
        }
        $canonica = RepresentacionCanonica::deReceta($receta->load('items'));
        $resultado = $this->firma->firmarEnServidor($canonica, $profesional->id);
        if (! $resultado->valida) {
            throw new HttpException(422, 'No se pudo firmar la receta.');
        }
        $receta->update([
            'firmada_en' => now(),
            'firma_valor' => $resultado->firma,
            'firma_certificado' => $resultado->certificado,
            'firma_sello_tiempo' => $resultado->selloTiempo,
            'hash_contenido' => hash('sha256', $canonica),
        ]);

        return $receta;
    }

    private function guardarItems(Receta $receta, array $items): void
    {
        foreach ($items as $item) {
            $receta->items()->create([
                'denominacion_libre' => $item['denominacion'],
                'dosis' => $item['dosis'],
                'frecuencia' => $item['frecuencia'],
                'duracion' => $item['duracion'],
                'indicaciones' => $item['indicaciones'] ?? null,
            ]);
        }
    }

    private function profesionalQueFirma(Usuario $usuario)
    {
        $profesional = $usuario->profesional();
        if (! $profesional) {
            throw new HttpException(403, 'Solo un odontólogo puede emitir recetas.');
        }

        return $profesional;
    }

    private function exigirAutorYBorrador(Receta $receta, Usuario $usuario)
    {
        if ($receta->estaFirmada()) {
            throw new HttpException(409, 'La receta está firmada y no admite cambios.');
        }
        $profesional = $this->profesionalQueFirma($usuario);
        if ($profesional->id !== $receta->profesional_id) {
            throw new HttpException(403, 'Solo el profesional que emitió la receta puede modificarla o firmarla.');
        }

        return $profesional;
    }
}
