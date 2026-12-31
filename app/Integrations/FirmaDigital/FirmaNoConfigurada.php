<?php

namespace App\Integrations\FirmaDigital;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** Sin proveedor de firma digital (DECISIÓN ABIERTA) no se firma: se avisa en vez de fallar. */
class FirmaNoConfigurada implements FirmaDigital
{
    public function verificarFirmaDelCliente(string $representacionCanonica, string $firma, string $certificado): ResultadoFirma
    {
        $this->sinProveedor();
    }

    public function firmarEnServidor(string $representacionCanonica, int $profesionalId): ResultadoFirma
    {
        $this->sinProveedor();
    }

    private function sinProveedor(): never
    {
        throw new HttpException(422, 'La firma digital todavía no tiene un proveedor configurado.');
    }
}
