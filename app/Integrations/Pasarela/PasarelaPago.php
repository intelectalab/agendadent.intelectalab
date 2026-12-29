<?php

namespace App\Integrations\Pasarela;

/**
 * DECISIÓN ABIERTA: proveedor de pasarela de pago (comercial).
 * El diccionario lista culqi, izipay, niubiz, mercadopago, yape_qr, plin_qr y
 * transferencia_manual; ninguno se acopla al dominio (CLAUDE.md 2.17).
 */
interface PasarelaPago
{
    /** Devuelve la URL de redirección o el contenido del QR del proveedor. */
    public function iniciarCobro(string $tokenSolicitud, string $monto, string $moneda): string;

    /** Verifica la firma del webhook antes de procesarlo. */
    public function webhookEsAutentico(string $cuerpo, array $cabeceras): bool;
}
