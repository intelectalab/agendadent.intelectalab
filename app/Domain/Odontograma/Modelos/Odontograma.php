<?php

namespace App\Domain\Odontograma\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Odontograma extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'odontograma';

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public const TIPO_INICIAL = 'inicial';

    public const TIPO_EVOLUCION = 'evolucion';

    protected $casts = ['firmado_en' => 'datetime'];

    public function hallazgos()
    {
        return $this->hasMany(Hallazgo::class);
    }
}
