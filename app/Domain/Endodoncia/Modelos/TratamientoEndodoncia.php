<?php

namespace App\Domain\Endodoncia\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class TratamientoEndodoncia extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'tratamiento_endodoncia';

    public const PULPAR = [
        'pulpa_sana' => 'Pulpa sana', 'pulpitis_reversible' => 'Pulpitis reversible',
        'pulpitis_irreversible_sintomatica' => 'Pulpitis irreversible sintomática', 'pulpitis_irreversible_asintomatica' => 'Pulpitis irreversible asintomática',
        'necrosis_pulpar' => 'Necrosis pulpar', 'previamente_tratado' => 'Previamente tratado', 'previamente_iniciado' => 'Previamente iniciado',
    ];

    public const PERIAPICAL = [
        'tejidos_normales' => 'Tejidos apicales normales', 'periodontitis_apical_sintomatica' => 'Periodontitis apical sintomática',
        'periodontitis_apical_asintomatica' => 'Periodontitis apical asintomática', 'absceso_apical_agudo' => 'Absceso apical agudo',
        'absceso_apical_cronico' => 'Absceso apical crónico', 'osteitis_condensante' => 'Osteítis condensante',
    ];

    public const CONDUCTOS = ['unico' => 'Único', 'MB' => 'MB', 'MB2' => 'MB2', 'DB' => 'DB', 'P' => 'P', 'MV' => 'MV', 'DV' => 'DV', 'V' => 'V', 'L' => 'L', 'M' => 'M', 'D' => 'D'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function conductos()
    {
        return $this->hasMany(Conducto::class, 'tratamiento_id');
    }
}
