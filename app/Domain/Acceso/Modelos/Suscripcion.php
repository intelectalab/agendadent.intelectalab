<?php

namespace App\Domain\Acceso\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;

/** Lo que la empresa contrató. Los topes vienen del contrato; vacío = sin tope (§16). */
class Suscripcion extends ModeloDeEmpresa
{
    protected $table = 'suscripcion';

    protected $casts = ['vigente_desde' => 'date', 'vigente_hasta' => 'date'];

    public const CUOTAS = [
        'citas' => ['cuota_citas_temporal', 'citas_usadas', 'citas'],
        'atenciones' => ['cuota_atenciones_temporal', 'atenciones_usadas', 'atenciones'],
        'registros_caja' => ['cuota_caja_temporal', 'registros_caja_usados', 'registros de caja'],
    ];

    public static function vigente(): ?self
    {
        return self::where('estado', 'activa')->latest('id')->first();
    }
}
