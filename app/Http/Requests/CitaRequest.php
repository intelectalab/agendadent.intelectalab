<?php

namespace App\Http\Requests;

use App\Domain\Agenda\Modelos\Sillon;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Domain\Pacientes\Modelos\Paciente;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

class CitaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $existe = fn (string $modelo) => function ($atributo, $valor, $fallar) use ($modelo) {
            // La búsqueda pasa por el scope de empresa: un id de otra clínica no existe.
            if (! $modelo::where('uuid', $valor)->exists()) {
                $fallar('Selecciona una opción válida.');
            }
        };

        return [
            'paciente' => ['required', 'uuid', $existe(Paciente::class)],
            'profesional' => ['required', 'uuid', $existe(Profesional::class)],
            'sillon' => ['required', 'uuid', $existe(Sillon::class)],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'hora' => ['required', 'date_format:H:i'],
            'duracion' => ['required', 'integer', 'in:'.implode(',', config('agendadent.agenda.duraciones'))],
            'motivo' => ['nullable', 'max:255'],
            // Cita de instalación de un trabajo de laboratorio: solo si ya llegó.
            'orden' => ['nullable', 'uuid', function ($a, $v, $fallar) {
                $orden = \App\Domain\Laboratorio\Modelos\OrdenLaboratorio::where('uuid', $v)->first();
                if (! $orden) {
                    $fallar('Selecciona una opción válida.');
                } elseif (! in_array($orden->estado, ['recibida', 'probada'], true)) {
                    $fallar('El trabajo de laboratorio aún no llegó: la cita de instalación se agenda cuando esté recibido.');
                }
            }],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'Este campo es obligatorio.',
            'uuid' => 'Selecciona una opción válida.',
            'date_format' => 'El formato no es válido.',
        ];
    }

    /** Datos listos para la acción, con ids internos y horas en UTC. */
    public function datosCita(): array
    {
        $inicio = Carbon::createFromFormat('Y-m-d H:i', $this->input('fecha').' '.$this->input('hora'), config('agendadent.zona_horaria'))->utc();

        return [
            'paciente_id' => Paciente::where('uuid', $this->input('paciente'))->value('id'),
            'profesional_id' => Profesional::where('uuid', $this->input('profesional'))->value('id'),
            'sillon_id' => Sillon::where('uuid', $this->input('sillon'))->value('id'),
            'inicia_en' => $inicio,
            'termina_en' => $inicio->copy()->addMinutes((int) $this->input('duracion')),
            'motivo' => $this->input('motivo'),
            'orden_laboratorio_id' => $this->filled('orden') ? \App\Domain\Laboratorio\Modelos\OrdenLaboratorio::where('uuid', $this->input('orden'))->value('id') : null,
        ];
    }
}
