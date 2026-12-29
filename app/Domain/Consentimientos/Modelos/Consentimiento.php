<?php

namespace App\Domain\Consentimientos\Modelos;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Consentimiento extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'consentimiento';

    public const MEDIOS = [
        'manuscrito_digitalizado' => 'Firmado en papel y digitalizado',
        'biometrico_presencial' => 'Huella biométrica presencial',
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function atencion(): BelongsTo
    {
        return $this->belongsTo(Atencion::class);
    }

    public function plantilla(): BelongsTo
    {
        return $this->belongsTo(PlantillaConsentimiento::class);
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'registrado_por_id');
    }
}
