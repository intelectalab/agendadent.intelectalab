<?php

use App\Http\Middleware\ExigirPermiso;
use App\Http\Middleware\ExigirSeguridadDeCuenta;
use App\Http\Middleware\FijarEmpresaDelPortal;
use App\Http\Middleware\FijarEmpresaDesdeUsuario;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'empresa' => FijarEmpresaDesdeUsuario::class,
            'permiso' => ExigirPermiso::class,
            'seguridad' => ExigirSeguridadDeCuenta::class,
            'portal' => FijarEmpresaDelPortal::class,
        ]);
        $middleware->prependToPriorityList(before: \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class, prepend: FijarEmpresaDelPortal::class);
        // La empresa se fija antes de resolver los modelos de la URL (CLAUDE.md 2.1).
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: FijarEmpresaDesdeUsuario::class);
        $middleware->redirectGuestsTo(fn (Request $request) => $request->routeIs('portal.*') ? route('portal.ingresar', $request->route('empresa')) : route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => $request->routeIs('portal.*') ? route('portal.inicio', $request->route('empresa')) : route('inicio'));
        $middleware->web(append: [\App\Http\Middleware\SinCacheDelNavegador::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // El aviso de cuota agotada se guarda aquí: la transacción del acto ya se deshizo.
        $exceptions->render(function (\App\Domain\Acceso\Excepciones\CuotaAgotada $e) {
            \App\Domain\Acceso\Acciones\ControlarCuota::registrarAviso($e);

            return null;
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
