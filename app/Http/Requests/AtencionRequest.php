<?php

namespace App\Http\Requests;

use App\Domain\HistoriaClinica\Modelos\Atencion;
use Illuminate\Foundation\Http\FormRequest;

class AtencionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // El permiso lo exige la ruta.
    }

    /** Los cinco campos normados no se desactivan (CLAUDE.md 2.19). */
    public function rules(): array
    {
        return [
            'tipo' => ['required', 'in:'.implode(',', array_keys(Atencion::TIPOS))],
            'motivo_consulta' => ['required', 'max:5000'],
            'anamnesis' => ['nullable', 'max:10000'],
            'examen' => ['nullable', 'max:10000'],
            'plan_terapeutico' => ['nullable', 'max:10000'],
            'servicio' => ['nullable', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return ['required' => 'Este campo es obligatorio.'];
    }
}
