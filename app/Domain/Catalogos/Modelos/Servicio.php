<?php

namespace App\Domain\Catalogos\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Servicio extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'servicio';

    protected $casts = ['precio_lista' => 'decimal:2', 'requiere_pieza' => 'boolean', 'activo' => 'boolean'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function nombreAfectacion(): string
    {
        return config('agendadent.afectaciones_igv')[$this->tipo_afectacion_igv] ?? $this->tipo_afectacion_igv;
    }
}
