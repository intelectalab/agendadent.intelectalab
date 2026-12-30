<?php

namespace App\Domain\Mensajeria\Acciones;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Controles\Acciones\GestionarControles;
use App\Domain\Controles\Modelos\ControlProgramado;
use App\Domain\Controles\Modelos\PreferenciaContacto;
use App\Domain\Controles\Modelos\ReglaControl;
use App\Domain\Empresa\Modelos\Empresa;
use App\Domain\Mensajeria\Modelos\MensajeEnviado;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Http\Controllers\ControlController;
use App\Integrations\WhatsApp\ErrorDeEnvio;
use App\Integrations\WhatsApp\MensajeriaWhatsApp;
use App\Support\Tenancy\ContextoEmpresa;
use Illuminate\Support\Carbon;

/**
 * Único punto de salida de mensajes al paciente (CLAUDE.md 2.11): consulta la
 * preferencia de contacto, registra en la bitácora y nunca incluye datos clínicos.
 */
class EnviarMensaje
{
    public function __construct(private MensajeriaWhatsApp $whatsapp) {}

    /** @return MensajeEnviado|null null cuando el paciente no acepta recordatorios o no tiene celular. */
    public function whatsapp(Paciente $paciente, string $origen, ?int $referenciaId, string $plantilla, array $variables, ?Usuario $usuario = null): ?MensajeEnviado
    {
        $acepta = $origen === 'campania' ? PreferenciaContacto::aceptaCampanias($paciente->id) : PreferenciaContacto::aceptaRecordatorios($paciente->id);
        if (! $acepta) {
            return null;
        }
        $telefono = ControlController::whatsapp($paciente->telefono);
        if (! $telefono) {
            return null;
        }

        $mensaje = MensajeEnviado::create([
            'paciente_id' => $paciente->id, 'canal' => 'whatsapp', 'origen' => $origen, 'referencia_id' => $referenciaId,
            'plantilla' => $plantilla, 'variables' => $variables, 'telefono' => $telefono, 'usuario_id' => $usuario?->id,
        ]);
        try {
            $id = $this->whatsapp->enviarPlantilla($telefono, $plantilla, $variables);
            $mensaje->update(['estado' => 'enviado', 'proveedor_id' => $id, 'enviado_en' => now()]);
        } catch (ErrorDeEnvio|\Illuminate\Http\Client\ConnectionException $e) {
            $mensaje->update(['estado' => 'fallido', 'error' => mb_substr($e->getMessage(), 0, 500)]);
        }

        return $mensaje;
    }

    /** El aviso que recepción manda a mano desde su propio WhatsApp también queda en la bitácora. */
    public function registrarManual(Paciente $paciente, string $origen, ?int $referenciaId, Usuario $usuario): void
    {
        MensajeEnviado::create([
            'paciente_id' => $paciente->id, 'canal' => 'whatsapp_manual', 'origen' => $origen, 'referencia_id' => $referenciaId,
            'plantilla' => 'manual', 'telefono' => ControlController::whatsapp($paciente->telefono), 'usuario_id' => $usuario->id,
            'estado' => 'enviado', 'enviado_en' => now(),
        ]);
    }

    /**
     * Recordatorios del día para la empresa activa: citas de mañana y controles que
     * entran en su ventana de aviso. Cada uno sale una sola vez.
     *
     * @return array{citas:int, controles:int, fallidos:int, omitidos:int}
     */
    public function recordatoriosDelDia(?Usuario $usuario = null): array
    {
        $zona = config('agendadent.zona_horaria');
        $plantillas = config('agendadent.whatsapp.plantillas');
        $empresa = Empresa::find(app(ContextoEmpresa::class)->empresaId());
        $clinica = $empresa->nombre_comercial ?? $empresa->razon_social;
        $resumen = ['citas' => 0, 'controles' => 0, 'fallidos' => 0, 'omitidos' => 0];
        $contar = function (?MensajeEnviado $m, string $tipo) use (&$resumen) {
            $resumen[$m === null ? 'omitidos' : ($m->estado === 'fallido' ? 'fallidos' : $tipo)]++;
        };

        $manana = now($zona)->addDay();
        Cita::with(['paciente', 'sillon.sede'])->whereIn('estado', ['programada', 'confirmada'])->whereNull('recordatorio_enviado_en')
            ->whereBetween('inicia_en', [$manana->copy()->startOfDay()->utc(), $manana->copy()->endOfDay()->utc()])
            ->orderBy('inicia_en')->get()
            ->each(function (Cita $cita) use ($plantillas, $clinica, $zona, $usuario, $contar) {
                $inicio = Carbon::parse($cita->inicia_en)->timezone($zona)->locale('es');
                $m = $this->whatsapp($cita->paciente, 'cita', $cita->id, $plantillas['cita'], [
                    strtok($cita->paciente->nombres, ' '), $clinica, $inicio->isoFormat('dddd D [de] MMMM'), $inicio->format('H:i'), $cita->sillon->sede->direccion,
                ], $usuario);
                if ($m && $m->estado !== 'fallido') {
                    $cita->forceFill(['recordatorio_enviado_en' => now()])->save();
                }
                $contar($m, 'citas');
            });

        $hoy = now($zona)->startOfDay();
        ControlProgramado::with('paciente')->where('estado', 'programado')->where('avisos', 0)->get()
            ->filter(function (ControlProgramado $c) use ($hoy) {
                $regla = ReglaControl::find($c->regla_control_id);

                return in_array($regla->canal, ['whatsapp', 'ambos'], true) && $c->vence_el->lte($hoy->copy()->addDays(ReglaControl::general()->dias_antelacion));
            })
            ->each(function (ControlProgramado $c) use ($plantillas, $clinica, $usuario, $contar) {
                $m = $this->whatsapp($c->paciente, 'control', $c->id, $plantillas['control'], [strtok($c->paciente->nombres, ' '), $clinica], $usuario);
                if ($m && $m->estado !== 'fallido') {
                    app(GestionarControles::class)->avisar($c);
                }
                $contar($m, 'controles');
            });

        return $resumen;
    }
}
