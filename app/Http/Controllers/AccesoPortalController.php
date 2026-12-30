<?php

namespace App\Http\Controllers;

use App\Domain\Pacientes\Modelos\Paciente;
use App\Domain\Portal\Modelos\SolicitudCita;
use App\Domain\Portal\Modelos\UsuarioPaciente;
use App\Mail\InvitacionPortal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Lo que hace la clínica con el portal: invitar, quitar acceso y atender solicitudes de cita. */
class AccesoPortalController extends Controller
{
    public function invitar(Request $request, Paciente $paciente)
    {
        $empresaId = $request->user()->empresa_id;
        $datos = $request->validate([
            'correo' => ['required', 'email', 'max:120', Rule::unique('usuario_paciente', 'correo')->where('empresa_id', $empresaId)->ignore($paciente->id, 'paciente_id')],
        ], ['correo.unique' => 'Ese correo ya lo usa otro paciente en el portal.']);
        $token = Str::random(48);
        $cuenta = UsuarioPaciente::firstOrNew(['paciente_id' => $paciente->id]);
        $cuenta->fill(['correo' => mb_strtolower($datos['correo']), 'activo' => true, 'invitado_por_id' => $cuenta->invitado_por_id ?? $request->user()->id]);
        $cuenta->forceFill(['token_activacion' => hash('sha256', $token), 'token_vence_en' => now()->addHours(72)])->save();

        $empresa = $request->user()->empresa;
        $enlace = route('portal.activar', [$empresa->uuid, $token]);
        Mail::to($cuenta->correo)->send(new InvitacionPortal(strtok($paciente->nombres, ' '), $empresa->nombre_comercial ?? $empresa->razon_social, $enlace));

        return back()->with('exito', 'Invitación enviada a '.$cuenta->correo.'.')->with('enlacePortal', $enlace);
    }

    public function revocar(Paciente $paciente)
    {
        UsuarioPaciente::where('paciente_id', $paciente->id)->update(['activo' => false, 'token_activacion' => null]);

        return back()->with('exito', 'Acceso al portal desactivado.');
    }

    public function solicitudes()
    {
        SolicitudCita::caducarVencidas();

        return view('portal.solicitudes', [
            'pendientes' => SolicitudCita::with('paciente', 'sede', 'profesional')->where('estado', 'pendiente')->orderBy('fecha_preferida')->get(),
            'recientes' => SolicitudCita::with('paciente', 'cita')->where('estado', '<>', 'pendiente')->orderByDesc('actualizado_en')->limit(20)->get(),
        ]);
    }

    public function rechazar(Request $request, SolicitudCita $solicitud)
    {
        abort_unless($solicitud->estado === 'pendiente', 409);
        $datos = $request->validate(['respuesta' => ['required', 'max:500']], ['respuesta.required' => 'Escribe qué le dirás al paciente.']);
        $solicitud->update(['estado' => 'rechazada', 'respuesta' => $datos['respuesta'], 'atendida_por_id' => $request->user()->id]);

        return back()->with('exito', 'Solicitud respondida.');
    }
}
