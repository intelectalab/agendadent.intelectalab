<?php

namespace App\Domain\Formularios\Modelos;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class FormularioRespuesta extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'formulario_respuesta';

    protected $casts = ['campos' => 'array', 'respuestas' => 'array', 'tiene_alertas' => 'boolean', 'completado_en' => 'datetime', 'revisado_en' => 'datetime'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function formulario()
    {
        return $this->belongsTo(FormularioAdmision::class, 'formulario_id');
    }

    public function paciente()
    {
        return $this->belongsTo(Paciente::class);
    }

    public function revisadoPor()
    {
        return $this->belongsTo(Usuario::class, 'revisado_por_id');
    }

    public function texto(array $campo): string
    {
        $v = $this->respuestas[$campo['clave']] ?? null;

        return match (true) {
            $v === null || $v === '' => '—',
            $campo['tipo'] === 'si_no' => $v === 'si' ? 'Sí' : 'No',
            $campo['tipo'] === 'fecha' => \Illuminate\Support\Carbon::parse($v)->format('d/m/Y'),
            default => (string) $v,
        };
    }

    public function esAlerta(array $campo): bool
    {
        $v = $this->respuestas[$campo['clave']] ?? null;

        return (! empty($campo['alerta']) && $v === 'si') || (! empty($campo['alerta_valor']) && $v === $campo['alerta_valor']);
    }
}
