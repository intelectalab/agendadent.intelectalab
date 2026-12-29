<?php

namespace App\Http\Controllers;

use App\Domain\Acceso\Modelos\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AccesoController extends Controller
{
    public function formulario()
    {
        $usuariosDemo = app()->environment('local') ? config('agendadent.usuarios_demo', []) : [];

        return view('acceso.login', compact('usuariosDemo'));
    }

    public function ingresar(Request $request)
    {
        $datos = $request->validate([
            'correo' => ['required', 'email'],
            'clave' => ['required'],
        ], ['required' => 'Este campo es obligatorio.', 'email' => 'El correo no es válido.']);

        $credenciales = ['correo' => $datos['correo'], 'password' => $datos['clave'], 'activo' => true];

        if (! Auth::attempt($credenciales)) {
            return back()->withErrors(['correo' => 'Correo o contraseña incorrectos.'])->onlyInput('correo');
        }

        $request->session()->regenerate();

        /** @var Usuario $usuario */
        $usuario = Auth::user();
        $usuario->forceFill(['ultimo_acceso_en' => now()])->saveQuietly();

        // Si tiene segundo factor, el middleware de seguridad pide el código antes de seguir.
        return redirect()->intended(route('inicio'));
    }

    public function salir(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
