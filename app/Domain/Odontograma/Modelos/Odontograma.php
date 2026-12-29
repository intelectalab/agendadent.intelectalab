<?php

namespace App\Domain\Odontograma\Modelos;

use App\Domain\HistoriaClinica\Modelos\Atencion;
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

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public const TIPO_INICIAL = 'inicial';

    public const TIPO_EVOLUCION = 'evolucion';

    public const DENTADURAS = ['permanente' => 'Permanente', 'decidua' => 'Decidua', 'mixta' => 'Mixta'];

    protected $casts = ['firmado_en' => 'datetime'];

    public function hallazgos()
    {
        return $this->hasMany(Hallazgo::class)->orderBy('pieza_fdi')->orderBy('id');
    }

    public function atencion()
    {
        return $this->belongsTo(Atencion::class);
    }

    public function previo()
    {
        return $this->belongsTo(self::class, 'odontograma_previo_id');
    }

    public function estaFirmado(): bool
    {
        return $this->firmado_en !== null;
    }

    public function nombre(): string
    {
        return $this->tipo === self::TIPO_INICIAL ? 'Odontograma inicial' : 'Evolución';
    }
}
