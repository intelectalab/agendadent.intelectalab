<?php

namespace App\Integrations\WhatsApp;

/**
 * Proveedor de WhatsApp Business. Todo envío consulta antes preferencia_contacto y
 * queda en mensaje_enviado (CLAUDE.md 2.11); esa regla vive en el dominio
 * (App\Domain\Mensajeria\Acciones\EnviarMensaje), no en el proveedor.
 */
interface MensajeriaWhatsApp
{
    /** Devuelve el id del mensaje en el proveedor. Lanza ErrorDeEnvio si no salió. */
    public function enviarPlantilla(string $telefono, string $plantilla, array $variables): string;

    public function esSimulado(): bool;
}
