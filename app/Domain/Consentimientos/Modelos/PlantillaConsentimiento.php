<?php

namespace App\Domain\Consentimientos\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class PlantillaConsentimiento extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'plantilla_consentimiento';

    protected $casts = ['activa' => 'boolean'];

    public const TIPOS = [
        'informado' => 'Consentimiento informado',
        'tratamiento_datos' => 'Tratamiento de datos personales',
        'uso_imagenes' => 'Uso de imágenes',
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** Reemplaza los campos {paciente}, {documento}, {profesional}, {clinica}, {fecha} y {procedimiento}. */
    public function textoPara(array $valores): string
    {
        return strtr($this->texto, collect($valores)->mapWithKeys(fn ($v, $k) => ['{'.$k.'}' => (string) $v])->all());
    }
}
