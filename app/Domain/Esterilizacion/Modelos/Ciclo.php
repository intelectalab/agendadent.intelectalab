<?php

namespace App\Domain\Esterilizacion\Modelos;

use App\Domain\Acceso\Modelos\Usuario;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Ciclo extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'ciclo_esterilizacion';

    protected $casts = ['inicio_en' => 'datetime', 'fin_en' => 'datetime', 'temperatura' => 'decimal:1', 'presion' => 'decimal:2'];

    public const RESULTADOS = ['conforme' => 'Conforme', 'no_conforme' => 'No conforme', 'anulado' => 'Anulado'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function equipo()
    {
        return $this->belongsTo(Equipo::class);
    }

    public function responsable()
    {
        return $this->belongsTo(Usuario::class, 'responsable_id');
    }

    public function anuladoPor()
    {
        return $this->belongsTo(Usuario::class, 'anulado_por_id');
    }

    public function paquetes()
    {
        return $this->hasMany(Paquete::class)->orderBy('codigo');
    }

    public function controles()
    {
        return $this->hasMany(ControlEsterilizacion::class)->orderBy('realizado_en');
    }
}
