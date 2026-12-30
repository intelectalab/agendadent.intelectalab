<?php

namespace App\Domain\Imagenes\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

/** Dato de salud (Ley 29733): nunca por URL pública, solo por ruta autenticada y auditada. */
class RegistroImagen extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'registro_imagen';

    protected $casts = ['tomado_el' => 'datetime'];

    public const TIPOS = [
        'intraoral_frontal' => 'Intraoral frontal', 'intraoral_lateral_der' => 'Intraoral lateral derecha', 'intraoral_lateral_izq' => 'Intraoral lateral izquierda',
        'oclusal_superior' => 'Oclusal superior', 'oclusal_inferior' => 'Oclusal inferior', 'extraoral_frontal' => 'Extraoral frontal', 'extraoral_perfil' => 'Extraoral de perfil',
        'sonrisa' => 'Sonrisa', 'panoramica' => 'Panorámica', 'cefalometrica' => 'Cefalométrica', 'modelo_3d' => 'Modelo 3D', 'otro' => 'Otra',
    ];

    public const ETAPAS = ['inicial' => 'Inicial', 'progreso' => 'Progreso', 'final' => 'Final', 'control' => 'Control'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}
