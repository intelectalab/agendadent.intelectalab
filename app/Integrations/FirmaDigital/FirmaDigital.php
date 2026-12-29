<?php

namespace App\Integrations\FirmaDigital;

/**
 * CLAUDE.md 2.5: se firma la representación canónica del acto, no el PDF.
 *
 * DECISIÓN ABIERTA: dónde vive la clave privada (en el equipo del profesional o
 * custodiada en servidor) y qué proveedor de firma se usa. Esta interfaz admite
 * los dos caminos que describe docs/api.md §4:
 *  - firmaDelCliente(): el cliente firmó con su certificado y aquí solo se verifica;
 *  - firmarEnServidor(): el servidor firma con una clave custodiada.
 */
interface FirmaDigital
{
    public function verificarFirmaDelCliente(string $representacionCanonica, string $firma, string $certificado): ResultadoFirma;

    public function firmarEnServidor(string $representacionCanonica, int $profesionalId): ResultadoFirma;
}
