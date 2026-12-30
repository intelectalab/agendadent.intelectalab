<?php

namespace App\Domain\HistoriaClinica\Acciones;

use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Empresa\Modelos\Sede;
use App\Domain\HistoriaClinica\Excepciones\AtencionFirmadaInmutable;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\HistoriaClinica\Modelos\HistoriaClinica;
use App\Domain\HistoriaClinica\Modelos\Profesional;

/** Crea o edita una atención en borrador. Una firmada no se toca (CLAUDE.md 2.2). */
class GuardarAtencion
{
    /** @param array{tipo:string,motivo_consulta:string,anamnesis:?string,examen:?string,plan_terapeutico:?string} $datos */
    public function crear(HistoriaClinica $historia, Profesional $profesional, array $datos, ?Atencion $corrige = null, ?Cita $cita = null): Atencion
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($historia, $profesional, $datos, $corrige, $cita) {
            // Abrir una atención nueva consume cuota; corregir una firmada, no (no es un acto nuevo).
            if (! $corrige && $profesional->usuario_id) {
                app(\App\Domain\Acceso\Acciones\ControlarCuota::class)->consumir(\App\Domain\Acceso\Modelos\Usuario::find($profesional->usuario_id), 'atenciones');
            }

            return Atencion::create([
            'historia_clinica_id' => $historia->id,
            // Pendiente: sede activa del usuario (usuario_sede). Hoy se usa la primera sede.
            'sede_id' => $cita?->sede_id ?? Sede::orderBy('id')->value('id'),
            'cita_id' => $cita?->id,
            'profesional_id' => $profesional->id,
            'corrige_atencion_id' => $corrige?->id,
            ...$this->campos($datos),
            ]);
        });
    }

    public function actualizar(Atencion $atencion, array $datos): Atencion
    {
        if ($atencion->estaFirmada()) {
            throw new AtencionFirmadaInmutable;
        }

        $atencion->update($this->campos($datos));

        return $atencion;
    }

    private function campos(array $datos): array
    {
        return [
            'tipo' => $datos['tipo'],
            'motivo_consulta' => $datos['motivo_consulta'],
            'anamnesis' => $datos['anamnesis'] ?? null,
            // DECISIÓN ABIERTA: estructura del examen estomatológico (jsonb). Por ahora, texto.
            'examen_estomatologico' => filled($datos['examen'] ?? null) ? ['descripcion' => $datos['examen']] : null,
            'plan_terapeutico' => $datos['plan_terapeutico'] ?? null,
            // Procedimiento principal: define a cuántos meses toca el próximo control.
            'servicio_id' => filled($datos['servicio'] ?? null) ? \App\Domain\Catalogos\Modelos\Servicio::where('uuid', $datos['servicio'])->value('id') : null,
        ];
    }
}
