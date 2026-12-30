<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\ContextoEmpresa;
use Closure;
use Illuminate\Http\Request;

/**
 * CLAUDE.md 2.1: la empresa activa sale SIEMPRE del usuario autenticado.
 * Corre antes del enlace de modelos de las rutas (ver bootstrap/app.php), para que
 * un identificador de otra empresa en la URL responda 404.
 */
class FijarEmpresaDesdeUsuario
{
    public function handle(Request $request, Closure $next)
    {
        $usuario = $request->user('web');

        if ($usuario === null || ! $usuario->activo || $usuario->empresa?->estado !== 'activa') {
            auth('web')->logout();

            return redirect()->route('login')->withErrors(['correo' => 'Tu acceso no está activo.']);
        }

        app(ContextoEmpresa::class)->fijar($usuario->empresa_id);

        return $next($request);
    }
}
