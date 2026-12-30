<?php

namespace App\Domain\Esterilizacion\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Equipo extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'equipo_esterilizacion';

    protected $casts = ['ultima_calibracion_en' => 'date', 'proxima_calibracion_en' => 'date', 'requiere_biologico' => 'boolean', 'activo' => 'boolean'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function sede()
    {
        return $this->belongsTo(\App\Domain\Empresa\Modelos\Sede::class);
    }

    public function ciclos()
    {
        return $this->hasMany(Ciclo::class)->orderByDesc('numero_ciclo');
    }

    public function controles()
    {
        return $this->hasMany(ControlEsterilizacion::class)->orderByDesc('realizado_en');
    }

    public function mantenimientos()
    {
        return $this->hasMany(Mantenimiento::class)->orderByDesc('realizado_el')->orderByDesc('id');
    }

    /** Lo que el equipo tiene pendiente, para mostrarlo como alerta. */
    public function alertas(): array
    {
        $hoy = now(config('agendadent.zona_horaria'))->startOfDay();
        $a = [];
        if ($this->requiere_biologico) {
            $a[] = 'Fue reparado o cambiado: falta el control biológico.';
        }
        if ($this->proxima_calibracion_en && $this->proxima_calibracion_en->lt($hoy)) {
            $a[] = 'Calibración vencida desde el '.$this->proxima_calibracion_en->format('d/m/Y').'.';
        } elseif ($this->proxima_calibracion_en && $this->proxima_calibracion_en->lte($hoy->copy()->addDays(30))) {
            $a[] = 'Calibración por vencer el '.$this->proxima_calibracion_en->format('d/m/Y').'.';
        }
        if ($this->frecuencia_biologico_dias) {
            $ultimo = $this->controles()->where('tipo', 'biologico')->where('resultado', 'conforme')->max('realizado_en');
            if (! $ultimo || \Illuminate\Support\Carbon::parse($ultimo)->addDays($this->frecuencia_biologico_dias)->lt($hoy)) {
                $a[] = 'Toca control biológico (cada '.$this->frecuencia_biologico_dias.' días).';
            }
        }

        return $a;
    }
}
