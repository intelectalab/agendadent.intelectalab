<?php

use App\Http\Middleware\ExigirPermiso;
use App\Http\Middleware\ExigirSeguridadDeCuenta;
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
        ]);
        // La empresa se fija antes de resolver los modelos de la URL (CLAUDE.md 2.1).
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: FijarEmpresaDesdeUsuario::class);
        $middleware->redirectGuestsTo('/login');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
