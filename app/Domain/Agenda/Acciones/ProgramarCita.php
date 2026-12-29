<?php

namespace App\Domain\Agenda\Acciones;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Agenda\Modelos\Sillon;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

/**
 * Crea o reprograma una cita. Verifica cruces antes de guardar para dar un mensaje
 * claro; la restricción de exclusión de la base de datos es la garantía final.
 */
class ProgramarCita
{
    public function crear(array $datos, Usuario $usuario): Cita
    {
        $sillon = Sillon::findOrFail($datos['sillon_id']);
        $this->verificarCruces($sillon->id, (int) $datos['profesional_id'], $datos['inicia_en'], $datos['termina_en']);

        return $this->guardando(fn () => Cita::create([
            'sede_id' => $sillon->sede_id,
            'sillon_id' => $sillon->id,
            'profesional_id' => $datos['profesional_id'],
            'paciente_id' => $datos['paciente_id'],
            'inicia_en' => $datos['inicia_en'],
            'termina_en' => $datos['termina_en'],
            'motivo' => $datos['motivo'] ?? null,
            'estado' => 'programada',
            'creada_por_id' => $usuario->id,
        ]));
    }

    public function reprogramar(Cita $cita, array $datos): Cita
    {
        if (! $cita->esEditable()) {
            throw ValidationException::withMessages(['inicia_en' => 'Solo se reprograma una cita programada o confirmada.']);
        }
        $sillon = Sillon::findOrFail($datos['sillon_id']);
        $this->verificarCruces($sillon->id, (int) $datos['profesional_id'], $datos['inicia_en'], $datos['termina_en'], $cita->id);

        return $this->guardando(function () use ($cita, $sillon, $datos) {
            $cita->update([
                'sede_id' => $sillon->sede_id,
                'sillon_id' => $sillon->id,
                'profesional_id' => $datos['profesional_id'],
                'inicia_en' => $datos['inicia_en'],
                'termina_en' => $datos['termina_en'],
                'motivo' => $datos['motivo'] ?? null,
            ]);

            return $cita;
        });
    }

    private function verificarCruces(int $sillonId, int $profesionalId, CarbonInterface $inicio, CarbonInterface $fin, ?int $excepto = null): void
    {
        $cruce = fn ($q) => $q->whereIn('estado', Cita::VIGENTES)
            ->where('inicia_en', '<', $fin)->where('termina_en', '>', $inicio)
            ->when($excepto, fn ($q) => $q->where('id', '!=', $excepto));

        if (Cita::where('sillon_id', $sillonId)->where($cruce)->exists()) {
            throw ValidationException::withMessages(['inicia_en' => 'El sillón ya tiene una cita en ese horario.']);
        }
        if (Cita::where('profesional_id', $profesionalId)->where($cruce)->exists()) {
            throw ValidationException::withMessages(['inicia_en' => 'El profesional ya tiene una cita en ese horario.']);
        }
    }

    private function guardando(callable $accion): Cita
    {
        try {
            return $accion();
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'sin_cruce')) {
                throw ValidationException::withMessages(['inicia_en' => 'Ese horario acaba de ocuparse. Elige otro.']);
            }
            throw $e;
        }
    }
}
