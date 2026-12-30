<?php

namespace App\Http\Controllers;

use App\Domain\Acceso\Modelos\Usuario;
use App\Mail\RecuperarClave;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Recuperar la contraseña por correo. La respuesta es la misma exista o no la
 * cuenta, para no revelar qué correos están registrados.
 */
class RecuperarClaveController extends Controller
{
    public const MINUTOS = 60;

    public function formulario()
    {
        return view('acceso.olvide-clave');
    }

    public function enviar(Request $request)
    {
        $datos = $request->validate(['correo' => ['required', 'email']], ['required' => 'Escribe tu correo.', 'email' => 'El correo no es válido.']);
        $usuario = Usuario::where('correo', mb_strtolower(trim($datos['correo'])))->where('activo', true)->first();

        if ($usuario) {
            $token = Str::random(64);
            DB::transaction(function () use ($usuario, $token, $request) {
                DB::table('recuperacion_clave')->where('usuario_id', $usuario->id)->whereNull('usado_en')->update(['usado_en' => now()]);
                DB::table('recuperacion_clave')->insert([
                    'usuario_id' => $usuario->id,
                    'token_hash' => hash('sha256', $token),
                    'expira_en' => now()->addMinutes(self::MINUTOS),
                    'ip' => $request->ip(),
                ]);
            });
            try {
                Mail::to($usuario->correo)->send(new RecuperarClave($usuario, route('clave.restablecer', $token), self::MINUTOS));
            } catch (\Throwable $e) {
                Log::error('No se pudo enviar el correo de recuperación', ['usuario' => $usuario->id, 'error' => $e->getMessage()]);
            }
        }

        return redirect()->route('login')->with('exito', 'Si el correo está registrado, te llegará un enlace para elegir una contraseña nueva. Revisa también la carpeta de spam.');
    }

    public function restablecer(string $token)
    {
        abort_unless($this->vigente($token), 410, 'El enlace venció o ya fue usado. Pide uno nuevo.');

        return view('acceso.restablecer-clave', ['token' => $token]);
    }

    public function guardar(Request $request, string $token)
    {
        $registro = $this->vigente($token);
        abort_unless($registro, 410, 'El enlace venció o ya fue usado. Pide uno nuevo.');

        $datos = $request->validate([
            'clave' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ], [
            'clave.required' => 'Escribe la contraseña nueva.',
            'clave.confirmed' => 'Las contraseñas no coinciden.',
            'clave.min' => 'Usa al menos 10 caracteres.',
        ]);

        DB::transaction(function () use ($registro, $datos) {
            Usuario::whereKey($registro->usuario_id)->update(['clave_hash' => Hash::make($datos['clave']), 'debe_cambiar_clave' => false]);
            DB::table('recuperacion_clave')->where('usuario_id', $registro->usuario_id)->whereNull('usado_en')->update(['usado_en' => now()]);
        });

        return redirect()->route('login')->with('exito', 'Listo. Ya puedes ingresar con tu contraseña nueva.');
    }

    private function vigente(string $token): ?object
    {
        return DB::table('recuperacion_clave')
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('usado_en')->where('expira_en', '>', now())
            ->first();
    }
}
