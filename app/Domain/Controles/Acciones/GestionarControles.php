<?php

namespace App\Domain\Controles\Acciones;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Controles\Modelos\ControlProgramado;
use App\Domain\Controles\Modelos\PreferenciaContacto;
use App\Domain\Controles\Modelos\ReglaControl;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ciclo de vida del control programado (docs/flujos-y-pantallas.md §5.2): nace al
 * firmar la atención, se avisa, se agenda o se descarta con motivo. Nadie lo crea a mano.
 */
class GestionarControles
{
    /** Se llama al firmar. Las correcciones no generan control: el acto ya lo generó. */
    public function alFirmar(Atencion $atencion): ?ControlProgramado
    {
        if ($atencion->corrige_atencion_id || ! $atencion->firmada_en) {
            return null;
        }
        $pacienteId = $atencion->historiaClinica()->value('paciente_id');
        $regla = ReglaControl::para($atencion->servicio_id);
        $fecha = $atencion->firmada_en->copy()->timezone(config('agendadent.zona_horaria'));

        // Una atención nueva reemplaza al control pendiente que tenía el paciente.
        ControlProgramado::where('paciente_id', $pacienteId)->whereIn('estado', ControlProgramado::ABIERTOS)->get()
            ->each(fn ($c) => $c->update(['estado' => 'descartado', 'motivo_descarte' => 'Reemplazado por el control de la atención del '.$fecha->format('d/m/Y').'.']));

        // En ortodoncia el profesional fija la fecha del siguiente control en la misma sesión.
        $orto = \App\Domain\Ortodoncia\Modelos\ControlOrtodoncia::where('atencion_id', $atencion->id)->value('proximo_control_el');

        return ControlProgramado::create([
            'sede_id' => $atencion->sede_id,
            'paciente_id' => $pacienteId,
            'regla_control_id' => $regla->id,
            'atencion_origen_id' => $atencion->id,
            'servicio_id' => $atencion->servicio_id,
            'profesional_id' => $atencion->profesional_id,
            'vence_el' => $orto ? \Illuminate\Support\Carbon::parse($orto)->toDateString() : $fecha->copy()->addMonthsNoOverflow($regla->meses_hasta_control)->toDateString(),
        ]);
    }

    /** Registra el aviso. Antes consulta la preferencia de contacto (Ley 29733). */
    public function avisar(ControlProgramado $control): ControlProgramado
    {
        if (! $control->estaAbierto()) {
            throw ValidationException::withMessages(['control' => 'Este control ya no está pendiente.']);
        }
        if (! PreferenciaContacto::aceptaRecordatorios($control->paciente_id)) {
            throw ValidationException::withMessages(['control' => 'El paciente pidió no recibir recordatorios.']);
        }
        $control->update(['estado' => 'avisado', 'avisado_en' => now(), 'avisos' => $control->avisos + 1]);

        return $control;
    }

    public function descartar(ControlProgramado $control, string $motivo, Usuario $usuario, bool $noDeseaRecordatorios = false): void
    {
        if (! $control->estaAbierto()) {
            throw ValidationException::withMessages(['motivo' => 'Este control ya no está pendiente.']);
        }
        DB::transaction(function () use ($control, $motivo, $usuario, $noDeseaRecordatorios) {
            $control->update(['estado' => 'descartado', 'motivo_descarte' => $motivo, 'descartado_por_id' => $usuario->id]);
            if ($noDeseaRecordatorios) {
                PreferenciaContacto::updateOrCreate(['paciente_id' => $control->paciente_id], ['acepta_recordatorios' => false, 'revocado_en' => now()]);
            }
        });
    }

    /** Si el paciente agenda, el control se cierra solo. */
    public function alAgendar(Cita $cita): void
    {
        ControlProgramado::where('paciente_id', $cita->paciente_id)->whereIn('estado', ControlProgramado::ABIERTOS)
            ->update(['estado' => 'agendado', 'cita_id' => $cita->id, 'actualizado_en' => now()]);
    }
}
