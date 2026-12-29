<?php

namespace App\Integrations\Reniec;

class ReniecSimulado implements ConsultaReniec
{
    public bool $caido = false;

    public function consultarDni(string $dni): ?array
    {
        if ($this->caido) {
            return null;
        }

        return ['nombres' => 'PACIENTE', 'apellido_paterno' => 'DE', 'apellido_materno' => 'PRUEBA'];
    }
}
