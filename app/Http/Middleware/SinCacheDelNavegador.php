<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Las páginas del sistema no se guardan en la memoria del navegador.
 * Así, con "atrás" o "adelante" el navegador vuelve a pedir la página:
 * si la sesión sigue abierta se ve normal, y si se cerró pide iniciar sesión.
 */
class SinCacheDelNavegador
{
    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);

        if (! $respuesta instanceof BinaryFileResponse && ! $respuesta instanceof StreamedResponse) {
            $respuesta->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private');
            $respuesta->headers->set('Pragma', 'no-cache');
            $respuesta->headers->set('Expires', '0');
        }

        return $respuesta;
    }
}
