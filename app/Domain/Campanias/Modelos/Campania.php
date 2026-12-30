<?php

namespace App\Domain\Campanias\Modelos;

use App\Domain\Acceso\Modelos\Usuario;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Campania extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'campania';

    protected $casts = ['criterio' => 'array', 'enviada_en' => 'datetime'];

    public const TIPOS = ['reactivacion' => 'Reactivación', 'control' => 'Control pendiente', 'promocional' => 'Promoción'];

    public const ESTADOS = ['borrador' => 'Borrador', 'enviada' => 'Enviada', 'cerrada' => 'Cerrada'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function destinatarios()
    {
        return $this->hasMany(CampaniaDestinatario::class);
    }

    public function creadaPor()
    {
        return $this->belongsTo(Usuario::class, 'creada_por_id');
    }

    /** El criterio en palabras, para que se entienda a quién le llega. */
    public function describirCriterio(): string
    {
        $c = $this->criterio;
        $partes = [];
        if (! empty($c['meses_sin_venir'])) {
            $partes[] = 'no vienen hace '.$c['meses_sin_venir'].' meses o más';
        }
        if (! empty($c['plan_no_aceptado'])) {
            $partes[] = 'tienen un presupuesto sin aceptar';
        }
        if (! empty($c['tratamiento_pendiente'])) {
            $partes[] = 'tienen tratamientos aceptados sin hacer';
        }
        $texto = 'Pacientes que '.implode(' o ', $partes);
        if (! empty($c['edad_min']) || ! empty($c['edad_max'])) {
            $texto .= ', de '.($c['edad_min'] ?? 0).' a '.($c['edad_max'] ?? 120).' años';
        }

        return $texto;
    }
}
