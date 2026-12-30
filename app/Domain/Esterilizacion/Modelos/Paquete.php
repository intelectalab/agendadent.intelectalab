<?php

namespace App\Domain\Esterilizacion\Modelos;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Support\Tenancy\ModeloDeEmpresa;

class Paquete extends ModeloDeEmpresa
{
    protected $table = 'paquete_esterilizado';

    protected $casts = ['esterilizado_en' => 'datetime', 'caduca_el' => 'date', 'usado_en' => 'datetime'];

    public const ESTADOS = ['disponible' => 'Disponible', 'usado' => 'Usado', 'vencido' => 'Vencido', 'descartado' => 'Descartado'];

    public function ciclo()
    {
        return $this->belongsTo(Ciclo::class);
    }

    public function atencion()
    {
        return $this->belongsTo(Atencion::class, 'usado_en_atencion_id');
    }

    public function usadoPor()
    {
        return $this->belongsTo(Usuario::class, 'usado_por_id');
    }

    /** "Vencido" se deduce de la fecha: no hace falta un proceso que lo marque. */
    public function estadoVisible(): string
    {
        return $this->estado === 'disponible' && $this->caduca_el->lt(now(config('agendadent.zona_horaria'))->startOfDay()) ? 'vencido' : $this->estado;
    }
}
