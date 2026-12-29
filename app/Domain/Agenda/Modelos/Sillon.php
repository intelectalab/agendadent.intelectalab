<?php

namespace App\Domain\Agenda\Modelos;

use App\Domain\Empresa\Modelos\Sede;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Sillon extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'sillon';

    protected $casts = ['activo' => 'boolean'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class);
    }
}
