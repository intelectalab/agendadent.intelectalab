<?php

namespace App\Domain\Agenda\Acciones;

use App\Domain\Agenda\Modelos\Cita;
use Symfony\Component\HttpKernel\Exception\HttpException;

class CambiarEstadoCita
{
    public function ejecutar(Cita $cita, string $estado, ?string $motivo = null): Cita
    {
        if (! $cita->puedePasarA($estado)) {
            $actual = Cita::ESTADOS[$cita->estado];
            $nuevo = Cita::ESTADOS[$estado] ?? $estado;
            throw new HttpException(409, "Una cita en estado «{$actual}» no puede pasar a «{$nuevo}».");
        }
        if ($estado === 'cancelada' && blank($motivo)) {
            throw new HttpException(422, 'Indica el motivo de la cancelación.');
        }

        $cambios = ['estado' => $estado];
        if ($estado === 'en_sala_espera') {
            $cambios['llego_el'] = now();
        }
        if ($estado === 'en_atencion') {
            $cambios['paso_a_sillon_el'] = now();
        }
        if ($estado === 'cancelada') {
            $cambios['motivo_cancelacion'] = $motivo;
        }

        $cita->update($cambios);

        return $cita;
    }
}
