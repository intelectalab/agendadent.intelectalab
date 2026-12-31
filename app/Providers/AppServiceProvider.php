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
        } else {
            // En un servidor, mientras no haya proveedores: RENIEC queda "sin respuesta" y la
            // firma se rechaza con aviso. FIRMA_SIMULADA=true solo para un servidor de demostración.
            $this->app->singleton(ConsultaReniec::class, \App\Integrations\Reniec\ReniecNoConfigurado::class);
            $this->app->singleton(FirmaDigital::class, config('agendadent.firma_simulada') ? FirmaSimulada::class : \App\Integrations\FirmaDigital\FirmaNoConfigurada::class);
        }

        // WhatsApp: real solo si hay credenciales de Meta en el .env y no son pruebas.
        $this->app->singleton(\App\Integrations\WhatsApp\MensajeriaWhatsApp::class, function () {
            $config = config('agendadent.whatsapp');

            return filled($config['token']) && filled($config['phone_number_id']) && ! $this->app->environment('testing')
                ? new \App\Integrations\WhatsApp\WhatsAppCloud($config)
                : new \App\Integrations\WhatsApp\WhatsAppSimulado;
        });
    }

    public function boot(): void
    {
        //
    }
}
