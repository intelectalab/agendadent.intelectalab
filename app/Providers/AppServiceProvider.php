<?php

namespace App\Providers;

use App\Integrations\FirmaDigital\FirmaDigital;
use App\Integrations\FirmaDigital\FirmaSimulada;
use App\Integrations\Reniec\ConsultaReniec;
use App\Integrations\Reniec\ReniecSimulado;
use App\Support\Tenancy\ContextoEmpresa;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Una empresa activa por petición o por trabajo en cola.
        $this->app->scoped(ContextoEmpresa::class);

        // Integraciones: simuladas en local y pruebas (CLAUDE.md 2.9).
        // Las reales se enlazan cuando se elija proveedor (DECISIÓN ABIERTA).
        if ($this->app->environment(['local', 'testing'])) {
            $this->app->singleton(ConsultaReniec::class, ReniecSimulado::class);
            $this->app->singleton(FirmaDigital::class, FirmaSimulada::class);
        }
    }

    public function boot(): void
    {
        //
    }
}
