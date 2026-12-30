<?php

namespace App\Integrations\WhatsApp;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Sin credenciales no sale nada: se registra como enviado para poder demostrar el flujo. */
class WhatsAppSimulado implements MensajeriaWhatsApp
{
    public static array $enviados = [];

    public function enviarPlantilla(string $telefono, string $plantilla, array $variables): string
    {
        $id = 'simulado-'.Str::uuid();
        self::$enviados[] = compact('telefono', 'plantilla', 'variables', 'id');
        Log::info('WhatsApp simulado', ['plantilla' => $plantilla, 'telefono' => substr($telefono, 0, 5).'****']);

        return $id;
    }

    public function esSimulado(): bool
    {
        return true;
    }
}
