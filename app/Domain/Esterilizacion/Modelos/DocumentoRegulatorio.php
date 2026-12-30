<?php

namespace App\Domain\Esterilizacion\Modelos;

use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class DocumentoRegulatorio extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'documento_regulatorio';

    protected $casts = ['emitido_el' => 'date', 'vence_el' => 'date', 'renovado' => 'boolean'];

    public const TIPOS = [
        'licencia_ipen' => 'Licencia IPEN (rayos X)', 'calibracion_autoclave' => 'Calibración de autoclave', 'colegiatura' => 'Colegiatura / habilitación',
        'categorizacion_renipress' => 'Categorización RENIPRESS', 'licencia_funcionamiento' => 'Licencia de funcionamiento', 'otro' => 'Otro',
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function profesional()
    {
        return $this->belongsTo(Profesional::class);
    }

    public function sede()
    {
        return $this->belongsTo(\App\Domain\Empresa\Modelos\Sede::class);
    }

    /** vigente, por_vencer, vencido o renovado: se calcula con la fecha de hoy. */
    public function estado(): string
    {
        if ($this->renovado) {
            return 'renovado';
        }
        $hoy = now(config('agendadent.zona_horaria'))->startOfDay();
        if ($this->vence_el->lt($hoy)) {
            return 'vencido';
        }

        return $this->vence_el->lte($hoy->copy()->addDays($this->dias_alerta)) ? 'por_vencer' : 'vigente';
    }
}
