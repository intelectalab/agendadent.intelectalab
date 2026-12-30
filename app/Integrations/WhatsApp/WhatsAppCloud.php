<?php

namespace App\Integrations\WhatsApp;

use Illuminate\Support\Facades\Http;

/**
 * WhatsApp Business Cloud API de Meta. Envía plantillas aprobadas: fuera de la ventana
 * de 24 horas Meta solo permite plantillas, y los recordatorios siempre lo están.
 */
class WhatsAppCloud implements MensajeriaWhatsApp
{
    public function __construct(private array $config) {}

    public function enviarPlantilla(string $telefono, string $plantilla, array $variables): string
    {
        $url = sprintf('https://graph.facebook.com/%s/%s/messages', $this->config['version'], $this->config['phone_number_id']);
        $respuesta = Http::withToken($this->config['token'])->timeout(15)->acceptJson()->post($url, [
            'messaging_product' => 'whatsapp',
            'to' => $telefono,
            'type' => 'template',
            'template' => [
                'name' => $plantilla,
                'language' => ['code' => $this->config['idioma']],
                'components' => [[
                    'type' => 'body',
                    'parameters' => array_map(fn ($v) => ['type' => 'text', 'text' => (string) $v], array_values($variables)),
                ]],
            ],
        ]);

        if ($respuesta->failed() || ! $respuesta->json('messages.0.id')) {
            throw new ErrorDeEnvio($respuesta->json('error.message') ?? 'Error HTTP '.$respuesta->status());
        }

        return $respuesta->json('messages.0.id');
    }

    public function esSimulado(): bool
    {
        return false;
    }
}
