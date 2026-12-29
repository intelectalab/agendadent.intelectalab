<?php

namespace App\Http\Requests;

use App\Domain\Pacientes\Modelos\Paciente;
use Illuminate\Foundation\Http\FormRequest;

class RegistrarPacienteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Pendiente: permisos cuando exista el módulo de acceso.
    }

    public function rules(): array
    {
        return [
            'tipo_documento' => ['required', 'in:DNI,CE,PASAPORTE,SIN_DOCUMENTO'],
            'numero_documento' => [
                'nullable', 'required_unless:tipo_documento,SIN_DOCUMENTO', 'max:20',
                'regex:'.($this->input('tipo_documento') === 'DNI' ? '/^\d{8}$/' : '/^[A-Za-z0-9-]+$/'),
                // Único por empresa: la consulta ya va filtrada por el scope de empresa.
                function ($atributo, $valor, $fallar) {
                    if ($valor && Paciente::where('numero_documento', $valor)->exists()) {
                        $fallar('Ya existe un paciente con ese documento en esta clínica.');
                    }
                },
            ],
            'nombres' => ['required', 'max:120'],
            'apellido_paterno' => ['required', 'max:120'],
            'apellido_materno' => ['nullable', 'max:120'],
            'fecha_nacimiento' => ['required', 'date', 'before_or_equal:today'],
            'sexo' => ['required', 'in:F,M'],
            'telefono' => ['nullable', 'max:120'],
            'correo' => ['nullable', 'email', 'max:120'],
            // DECISIÓN ABIERTA: edad de corte para exigir apoderado. Por ahora es opcional.
            'apoderado_nombres' => ['nullable', 'max:240'],
            'apoderado_documento' => ['nullable', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'Este campo es obligatorio.',
            'required_unless' => 'Ingresa el número de documento.',
            'numero_documento.regex' => 'El DNI debe tener 8 dígitos.',
            'email' => 'El correo no es válido.',
            'before_or_equal' => 'La fecha no puede ser futura.',
        ];
    }

    /** empresa_id nunca se toma de la petición (CLAUDE.md 2.1). */
    public function datosPaciente(): array
    {
        $datos = $this->validated();
        if ($datos['tipo_documento'] === 'SIN_DOCUMENTO') {
            $datos['numero_documento'] = null;
        }

        return $datos;
    }
}
