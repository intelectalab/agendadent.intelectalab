<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Antes de usar el sistema: verificar el segundo factor si está activo, cambiar la
 * contraseña temporal y, para roles clínicos y administrador, activar el segundo
 * factor cuando es obligatorio (docs/convenciones.md §6).
 */
class ExigirSeguridadDeCuenta
{
    private const LIBRES = ['salir', 'segundo-factor', 'segundo-factor.verificar', 'cuenta.index', 'cuenta.clave', 'cuenta.segundo-factor', 'cuenta.segundo-factor.activar'];

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();
        if (! $usuario || $request->routeIs(...self::LIBRES)) {
            return $next($request);
        }

        if ($usuario->segundo_factor_activado_en && ! $request->session()->get('segundo_factor_verificado')) {
            return redirect()->guest(route('segundo-factor'));
        }
        if ($usuario->debe_cambiar_clave) {
            return redirect()->guest(route('cuenta.index'))->with('aviso', 'Por seguridad, cambia tu contraseña temporal antes de continuar.');
        }
        if (! $usuario->segundo_factor_activado_en && $usuario->requiereSegundoFactor() && config('agendadent.segundo_factor_obligatorio')) {
            return redirect()->guest(route('cuenta.segundo-factor'));
        }

        return $next($request);
    }
}
