<?php

namespace App\Http\Controllers\Concerns;

use App\Domain\Auditoria\RegistrarAccesoClinico;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use Illuminate\Http\Request;

/**
 * Fichas clínicas que cuelgan de una atención (periodontograma, endodoncia, implantes,
 * estética, ortodoncia): solo las edita su autor y solo mientras la atención es
 * borrador. Toda lectura queda en la auditoría de accesos.
 */
trait RegistroDeAtencion
{
    protected function esAutor(Request $request, Atencion $atencion): bool
    {
        return $request->user()->profesional()?->id === $atencion->profesional_id && $request->user()->tienePermiso('registrar_atencion');
    }

    protected function editable(Request $request, Atencion $atencion): bool
    {
        return $this->esAutor($request, $atencion) && ! $atencion->estaFirmada();
    }

    protected function exigirEdicion(Request $request, Atencion $atencion): void
    {
        abort_unless($this->esAutor($request, $atencion), 403, 'Solo el profesional de la atención puede editar esta ficha.');
        abort_if($atencion->estaFirmada(), 409, 'La atención está firmada y no admite cambios.');
    }

    protected function auditar(Request $request, Atencion $atencion, string $accion): void
    {
        $atencion->loadMissing('historiaClinica.paciente', 'profesional');
        app(RegistrarAccesoClinico::class)->registrar($request->user(), $atencion->historiaClinica->paciente_id, $accion, 'atencion:'.$atencion->uuid);
    }
}
