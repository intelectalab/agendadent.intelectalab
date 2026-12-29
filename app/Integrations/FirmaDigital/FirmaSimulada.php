<?php

namespace App\Integrations\FirmaDigital;

/** Solo para local y pruebas. No tiene ningún valor legal. */
class FirmaSimulada implements FirmaDigital
{
    public function verificarFirmaDelCliente(string $representacionCanonica, string $firma, string $certificado): ResultadoFirma
    {
        return new ResultadoFirma(true, $firma, $certificado, hash('sha256', $certificado), 'SELLO-SIMULADO');
    }

    public function firmarEnServidor(string $representacionCanonica, int $profesionalId): ResultadoFirma
    {
        return new ResultadoFirma(true, 'FIRMA-SIMULADA-'.hash('sha256', $representacionCanonica), 'CERT-SIMULADO', 'HUELLA-SIMULADA', 'SELLO-SIMULADO');
    }
}
