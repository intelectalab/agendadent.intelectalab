<?php

namespace App\Domain\Campos\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** Lo que cada clínica agrega a su ficha sin tocar la estructura normada (2.19). */
class CampoPersonalizado extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'campo_personalizado';

    protected $casts = ['opciones' => 'array', 'obligatorio' => 'boolean', 'activo' => 'boolean'];

    public const AMBITOS = [
        'paciente' => 'Ficha del paciente',
        'atencion' => 'Atención',
        'caso_ortodoncia' => 'Caso de ortodoncia',
        'sesion_estetica' => 'Sesión de estética',
    ];

    public const TIPOS = [
        'texto' => 'Texto corto',
        'texto_largo' => 'Texto largo',
        'numero' => 'Número',
        'fecha' => 'Fecha',
        'seleccion' => 'Lista de opciones',
        'booleano' => 'Sí / No',
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public static function delAmbito(string $ambito): Collection
    {
        return self::where('ambito', $ambito)->where('activo', true)->orderBy('orden')->orderBy('id')->get();
    }

    /** @return array<int, string|null> valores por id de campo */
    public static function valores(string $ambito, int $entidadId): array
    {
        return ValorCampoPersonalizado::where('entidad_id', $entidadId)
            ->whereIn('campo_id', self::where('ambito', $ambito)->pluck('id'))->pluck('valor', 'campo_id')->all();
    }

    public function regla(): array
    {
        $base = [$this->obligatorio ? 'required' : 'nullable'];

        return array_merge($base, match ($this->tipo) {
            'texto' => ['string', 'max:255'],
            'texto_largo' => ['string', 'max:5000'],
            'numero' => ['numeric', 'between:-999999999,999999999'],
            'fecha' => ['date_format:Y-m-d'],
            'seleccion' => [Rule::in($this->opciones ?? [])],
            'booleano' => ['in:0,1'],
        });
    }

    public function mostrar(?string $valor): string
    {
        if ($valor === null || $valor === '') {
            return '—';
        }

        return match ($this->tipo) {
            'booleano' => $valor === '1' ? 'Sí' : 'No',
            'fecha' => \Carbon\Carbon::parse($valor)->format('d/m/Y'),
            default => $valor,
        };
    }
}
