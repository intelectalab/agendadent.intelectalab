<?php

namespace App\Domain\Comisiones\Modelos;

use App\Domain\Catalogos\Modelos\Servicio;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Support\Tenancy\ModeloDeEmpresa;

class ReglaComision extends ModeloDeEmpresa
{
    protected $table = 'regla_comision';

    protected $casts = ['vigente_desde' => 'date', 'vigente_hasta' => 'date', 'valor' => 'decimal:2'];

    public const BASES = [
        'bruto' => 'Sobre el precio cobrado',
        'neto_de_laboratorio' => 'Descontando laboratorio',
        'neto_de_insumos' => 'Descontando insumos',
        'neto_total' => 'Descontando laboratorio e insumos',
    ];

    public const DEVENGUES = ['al_ejecutar' => 'Al ejecutar el tratamiento', 'al_cobrar' => 'A medida que el paciente paga'];

    public function profesional()
    {
        return $this->belongsTo(Profesional::class);
    }

    public function servicio()
    {
        return $this->belongsTo(Servicio::class);
    }

    public function describir(): string
    {
        return ($this->modo === 'porcentaje' ? rtrim(rtrim((string) $this->valor, '0'), '.').' %' : soles($this->valor).' por unidad').' · '.mb_strtolower(self::BASES[$this->base]);
    }
}
