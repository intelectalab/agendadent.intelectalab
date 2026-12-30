<?php

namespace App\Http\Controllers;

use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Cobranza\Modelos\Cuota;
use App\Domain\Cobranza\Modelos\Pago;
use App\Domain\Cobranza\Modelos\PlanTratamiento;
use App\Domain\Empresa\Modelos\Sede;
use App\Domain\Formularios\Modelos\FormularioAdmision;
use App\Domain\Formularios\Modelos\FormularioRespuesta;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Domain\Portal\Modelos\SolicitudCita;
use App\Domain\Portal\Modelos\UsuarioPaciente;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Portal del paciente (CLAUDE.md 2.10): solo sus citas, su cuenta, sus constancias y
 * sus formularios. Nada de historia clínica, diagnósticos ni notas del profesional.
 */
class PortalController extends Controller
{
    private function cuenta(): UsuarioPaciente
    {
        return Auth::guard('paciente')->user();
    }

    public function ingresar()
    {
        return Auth::guard('paciente')->check() ? redirect()->route('portal.inicio', request()->route('empresa')) : view('portal.ingresar');
    }

    public function autenticar(Request $request, string $empresa)
    {
        $datos = $request->validate(['correo' => ['required', 'email'], 'clave' => ['required']]);
        $llave = 'portal:'.$empresa.':'.mb_strtolower($datos['correo']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($llave, 5)) {
            return back()->withErrors(['correo' => 'Demasiados intentos. Espera un minuto.'])->onlyInput('correo');
        }
        $ok = Auth::guard('paciente')->attempt(['correo' => mb_strtolower($datos['correo']), 'password' => $datos['clave'], 'activo' => true]);
        if (! $ok) {
            RateLimiter::hit($llave, 60);

            return back()->withErrors(['correo' => 'Correo o contraseña incorrectos.'])->onlyInput('correo');
        }
        RateLimiter::clear($llave);
        $request->session()->regenerate();
        $this->cuenta()->forceFill(['ultimo_acceso_en' => now()])->save();

        return redirect()->route('portal.inicio', $empresa);
    }

    public function salir(Request $request, string $empresa)
    {
        Auth::guard('paciente')->logout();
        $request->session()->regenerateToken();

        return redirect()->route('portal.ingresar', $empresa);
    }

    private function porToken(string $token): ?UsuarioPaciente
    {
        return UsuarioPaciente::where('token_activacion', hash('sha256', $token))->where('token_vence_en', '>', now())->where('activo', true)->first();
    }

    public function activar(string $empresa, string $token)
    {
        $cuenta = $this->porToken($token);

        return view('portal.activar', ['cuenta' => $cuenta, 'token' => $token]);
    }

    public function guardarClave(Request $request, string $empresa, string $token)
    {
        $cuenta = $this->porToken($token);
        abort_unless($cuenta, 410, 'El enlace venció o ya se usó. Pide uno nuevo en la clínica.');
        $request->validate(['clave' => ['required', 'confirmed', Password::min(8)->letters()->numbers()]], ['clave.confirmed' => 'Las dos contraseñas no coinciden.']);
        $cuenta->forceFill(['clave_hash' => Hash::make($request->input('clave')), 'token_activacion' => null, 'token_vence_en' => null])->save();
        Auth::guard('paciente')->login($cuenta);
        $request->session()->regenerate();

        return redirect()->route('portal.inicio', $empresa)->with('ok', 'Listo, tu acceso está activo.');
    }

    public function inicio()
    {
        $paciente = $this->cuenta()->paciente;
        $zona = config('agendadent.zona_horaria');
        $citas = Cita::with('profesional', 'sillon.sede')->where('paciente_id', $paciente->id)->whereIn('estado', ['programada', 'confirmada'])
            ->where('inicia_en', '>=', now())->orderBy('inicia_en')->get();
        $solicitudes = SolicitudCita::with('sede')->where('paciente_id', $paciente->id)->where('solicitada_en', '>=', now()->subDays(60))->orderByDesc('id')->get();
        $planes = PlanTratamiento::whereHas('historiaClinica', fn ($q) => $q->where('paciente_id', $paciente->id))->whereIn('estado', PlanTratamiento::ACEPTADOS)->with('cuotas')->get();
        $saldo = round($planes->sum(fn ($p) => $p->saldo()), 2);
        $proximaCuota = Cuota::whereIn('plan_tratamiento_id', $planes->pluck('id'))->whereIn('estado', ['pendiente', 'parcial', 'vencida'])->orderBy('vence_el')->first();
        $pagos = Pago::where('paciente_id', $paciente->id)->orderByDesc('recibido_en')->limit(10)->get();
        $formularios = $this->formulariosPendientes($paciente->id);

        return view('portal.inicio', compact('paciente', 'citas', 'solicitudes', 'planes', 'saldo', 'proximaCuota', 'pagos', 'formularios', 'zona'));
    }

    /** Formularios del portal vigentes que el paciente aún no responde en su última versión. */
    private function formulariosPendientes(int $pacienteId)
    {
        $respondidos = FormularioRespuesta::where('paciente_id', $pacienteId)->pluck('formulario_id')->all();

        return FormularioAdmision::where('activo', true)->where('en_portal', true)->whereNotIn('id', $respondidos)->orderBy('nombre')->get();
    }

    public function solicitar()
    {
        return view('portal.solicitar', [
            'sedes' => Sede::orderBy('nombre')->get(),
            'profesionales' => Profesional::orderBy('apellidos')->get(),
        ]);
    }

    public function guardarSolicitud(Request $request, string $empresa)
    {
        $paciente = $this->cuenta()->paciente;
        $zona = config('agendadent.zona_horaria');
        $datos = $request->validate([
            'sede' => ['required', 'integer', Rule::exists('sede', 'id')->where('empresa_id', $this->cuenta()->empresa_id)],
            'profesional' => ['nullable', 'uuid'],
            'fecha_preferida' => ['required', 'date', 'after_or_equal:'.now($zona)->toDateString(), 'before:'.now($zona)->addMonths(3)->toDateString()],
            'franja_preferida' => ['required', Rule::in(array_keys(SolicitudCita::FRANJAS))],
            'motivo' => ['required', 'max:255'],
        ], ['fecha_preferida.after_or_equal' => 'Elige una fecha desde hoy.']);
        abort_if(SolicitudCita::where('paciente_id', $paciente->id)->where('estado', 'pendiente')->count() >= 3, 429, 'Ya tienes tres solicitudes pendientes. La clínica te responderá pronto.');

        SolicitudCita::create([
            'sede_id' => $datos['sede'], 'paciente_id' => $paciente->id,
            'profesional_preferido_id' => ! empty($datos['profesional']) ? Profesional::where('uuid', $datos['profesional'])->value('id') : null,
            'fecha_preferida' => $datos['fecha_preferida'], 'franja_preferida' => $datos['franja_preferida'], 'motivo' => $datos['motivo'],
            'estado' => 'pendiente', 'solicitada_en' => now(),
        ]);

        return redirect()->route('portal.inicio', $empresa)->with('ok', 'Recibimos tu solicitud. La clínica te confirmará el horario.');
    }

    public function cancelarSolicitud(string $empresa, SolicitudCita $solicitud)
    {
        abort_unless($solicitud->paciente_id === $this->cuenta()->paciente_id && $solicitud->estado === 'pendiente', 404);
        $solicitud->update(['estado' => 'cancelada']);

        return back()->with('ok', 'Solicitud cancelada.');
    }

    public function formulario(string $empresa, FormularioAdmision $formulario)
    {
        abort_unless($formulario->activo && $formulario->en_portal, 404);

        return view('portal.formulario', compact('formulario'));
    }

    public function responder(Request $request, string $empresa, FormularioAdmision $formulario)
    {
        abort_unless($formulario->activo && $formulario->en_portal, 404);
        $datos = $request->validate(FormularioAdmision::reglas($formulario->campos), [], collect($formulario->campos)->mapWithKeys(fn ($c) => ['r.'.$c['clave'] => '«'.$c['etiqueta'].'»'])->all());
        $respuestas = $datos['r'] ?? [];
        FormularioRespuesta::create([
            'formulario_id' => $formulario->id, 'version_formulario' => $formulario->version, 'campos' => $formulario->campos,
            'paciente_id' => $this->cuenta()->paciente_id, 'respuestas' => $respuestas,
            'tiene_alertas' => FormularioAdmision::hayAlertas($formulario->campos, $respuestas), 'origen' => 'portal', 'completado_en' => now(),
        ]);

        return redirect()->route('portal.inicio', $empresa)->with('ok', 'Gracias, guardamos tus respuestas.');
    }

    public function constancia(string $empresa, Pago $pago)
    {
        abort_unless($pago->paciente_id === $this->cuenta()->paciente_id, 404);
        $pago->load('aplicaciones.cuota.plan', 'paciente');

        return view('portal.constancia', compact('pago'));
    }
}
