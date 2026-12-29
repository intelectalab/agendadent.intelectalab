<?php

namespace App\Integrations\WhatsApp;

/**
 * DECISIÓN ABIERTA: proveedor de WhatsApp Business API (comercial).
 * Todo envío consulta antes preferencia_contacto y queda en mensaje_enviado
 * (CLAUDE.md 2.11); esa regla vive en el dominio, no en el proveedor.
 */
interface MensajeriaWhatsApp
{
    public function enviarPlantilla(string $telefono, string $plantilla, array $variables): string;
}
