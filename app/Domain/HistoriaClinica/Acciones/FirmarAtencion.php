<?php

namespace App\Domain\HistoriaClinica\Acciones;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\HistoriaClinica\Excepciones\AtencionFirmadaInmutable;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\HistoriaClinica\Modelos\HistoriaClinica;
use App\Domain\HistoriaClinica\RepresentacionCanonica;
use App\Integrations\FirmaDigital\FirmaDigital;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Firma un acto clínico (docs/api.md §4). Operación terminal: después, la base de
 * datos rechaza cualquier cambio.
 *
 * DECISIÓN ABIERTA: custodia de la clave. Aquí se usa el camino "firma en servidor"
 * de la interfaz FirmaDigital, que en local es simulado y no tiene valor legal.
 */
class FirmarAtencion
{
    public function __construct(private FirmaDigital $firma) {}

    public function ejecutar(Atencion $atencion, Usuario $usuario): Atencion
    {
        if ($atencion->estaFirmada()) {
            throw new AtencionFirmadaInmutable;
        }

        $profesional = $usuario->profesional();
        if ($profesional === null || $profesional->id !== $atencion->profesional_id) {
            throw new HttpException(403, 'Solo el profesional que registró la atención puede firmarla.');
        }
        if (blank($profesional->numero_colegiatura)) {
            throw new HttpException(422, 'El profesional no tiene número de colegiatura registrado y no puede firmar.');
        }

        $canonica = RepresentacionCanonica::de($atencion);
        $resultado = $this->firma->firmarEnServidor($canonica, $profesional->id);
        if (! $resultado->valida) {
            throw new HttpException(422, 'No se pudo firmar la atención.');
        }

        return DB::transaction(function () use ($atencion, $canonica, $resultado) {
            $atencion->update([
                'firmada_en' => now(),
                'firma_valor' => $resultado->firma,
                'firma_certificado' => $resultado->certificado,
                'firma_sello_tiempo' => $resultado->selloTiempo,
                'hash_contenido' => hash('sha256', $canonica),
            ]);

            HistoriaClinica::whereKey($atencion->historia_clinica_id)->update(['ultima_atencion_en' => now()]);

            // El odontograma de la atención forma parte del acto: se firma con ella.
            $odontograma = \App\Domain\Odontograma\Modelos\Odontograma::where('atencion_id', $atencion->id)->whereNull('firmado_en')->first();
            if ($odontograma) {
                app(\App\Domain\Odontograma\Acciones\GestionarOdontograma::class)->firmar($odontograma);
            }

            // El próximo control nace aquí, según la regla del procedimiento principal.
            app(\App\Domain\Controles\Acciones\GestionarControles::class)->alFirmar($atencion->refresh());

            return $atencion;
        });
    }
}
