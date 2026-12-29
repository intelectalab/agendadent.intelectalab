<?php

namespace App\Http\Controllers;

use App\Support\Seguridad\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/** Paso de verificación al ingresar, para usuarios con segundo factor activo. */
class SegundoFactorController extends Controller
{
    public function formulario(Request $request)
    {
        if ($request->session()->get('segundo_factor_verificado') || ! $request->user()->segundo_factor_activado_en) {
            return redirect()->route('inicio');
        }

        return view('acceso.segundo-factor');
    }

    public function verificar(Request $request)
    {
        $usuario = $request->user();
        $clave = 'segundo-factor:'.$usuario->id;
        if (RateLimiter::tooManyAttempts($clave, 5)) {
            return back()->withErrors(['codigo' => 'Demasiados intentos. Espera un minuto.']);
        }
        if (! Totp::verificar(decrypt($usuario->segundo_factor_secreto), (string) $request->input('codigo'))) {
            RateLimiter::hit($clave, 60);

            return back()->withErrors(['codigo' => 'El código no es válido.']);
        }
        RateLimiter::clear($clave);
        $request->session()->put('segundo_factor_verificado', true);

        return redirect()->intended(route('inicio'));
    }
}
