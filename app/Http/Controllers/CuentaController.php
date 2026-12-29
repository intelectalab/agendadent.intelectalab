<?php

namespace App\Http\Controllers;

use App\Support\Seguridad\Totp;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/** Mi cuenta: contraseña y segundo factor. */
class CuentaController extends Controller
{
    public function index(Request $request)
    {
        return view('cuenta.index', ['usuario' => $request->user()]);
    }

    public function cambiarClave(Request $request)
    {
        $usuario = $request->user();
        $datos = $request->validate([
            'clave_actual' => ['required'],
            'clave' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ], [
            'clave.confirmed' => 'Las contraseñas no coinciden.',
            'clave.min' => 'Usa al menos 10 caracteres.',
            'required' => 'Este campo es obligatorio.',
        ]);
        if (! Hash::check($datos['clave_actual'], $usuario->clave_hash)) {
            return back()->withErrors(['clave_actual' => 'La contraseña actual no es correcta.']);
        }
        if (Hash::check($datos['clave'], $usuario->clave_hash)) {
            return back()->withErrors(['clave' => 'La nueva contraseña debe ser distinta de la actual.']);
        }
        $usuario->update(['clave_hash' => Hash::make($datos['clave']), 'debe_cambiar_clave' => false]);

        return redirect()->intended(route('inicio'))->with('exito', 'Contraseña actualizada.');
    }

    public function configurarSegundoFactor(Request $request)
    {
        $usuario = $request->user();
        if ($usuario->segundo_factor_activado_en) {
            return redirect()->route('cuenta.index');
        }
        $secreto = $request->session()->get('segundo_factor_nuevo') ?? tap(Totp::generarSecreto(), fn ($s) => $request->session()->put('segundo_factor_nuevo', $s));
        $uri = Totp::uri($secreto, $usuario->correo, 'AgendaDent');
        $qr = (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd)))->writeString($uri);

        return view('cuenta.segundo-factor', [
            'secreto' => trim(chunk_split($secreto, 4, ' ')),
            'qr' => $qr,
            'obligatorio' => $usuario->requiereSegundoFactor(),
        ]);
    }

    public function activarSegundoFactor(Request $request)
    {
        $request->validate(['codigo' => ['required']], ['required' => 'Escribe el código de 6 dígitos.']);
        $secreto = $request->session()->get('segundo_factor_nuevo');
        if (! $secreto || ! Totp::verificar($secreto, $request->input('codigo'))) {
            return back()->withErrors(['codigo' => 'El código no es válido. Revisa la hora de tu teléfono e inténtalo con el código nuevo.']);
        }
        $request->user()->update(['segundo_factor_secreto' => encrypt($secreto), 'segundo_factor_activado_en' => now()]);
        $request->session()->forget('segundo_factor_nuevo');
        $request->session()->put('segundo_factor_verificado', true);

        return redirect()->intended(route('inicio'))->with('exito', 'Segundo factor activado. Desde ahora te pediremos un código al ingresar.');
    }
}
