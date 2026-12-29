<?php

namespace App\Domain\HistoriaClinica\Excepciones;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** docs/api.md §1: 409 ATENCION_FIRMADA_INMUTABLE. */
class AtencionFirmadaInmutable extends HttpException
{
    public function __construct()
    {
        parent::__construct(409, 'La atención ya fue firmada y no admite modificación. Para corregirla, crea una corrección.');
    }
}
