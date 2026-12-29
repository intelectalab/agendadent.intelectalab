<?php

namespace App\Integrations\FirmaDigital;

final class ResultadoFirma
{
    public function __construct(
        public readonly bool $valida,
        public readonly ?string $firma,
        public readonly ?string $certificado,
        public readonly ?string $huellaCertificado,
        public readonly ?string $selloTiempo,
    ) {}
}
