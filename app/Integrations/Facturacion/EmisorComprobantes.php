<?php

namespace App\Integrations\Facturacion;

/**
 * La emisión a SUNAT la hace GestorPro360; AgendaDent la consume (docs/api.md §7).
 * Es asíncrona: emitir() encola y devuelve; el resultado llega después.
 *
 * VACÍO DOCUMENTAL: no hay especificación del API de GestorPro360 (autenticación,
 * payload, webhook de resultado). La implementación real espera ese contrato.
 */
interface EmisorComprobantes
{
    /** @param array<string,mixed> $comprobante */
    public function emitir(array $comprobante, string $claveIdempotencia): string;
}
