<?php

namespace App\Domain\Odontograma\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;

class Hallazgo extends ModeloDeEmpresa
{
    protected $table = 'hallazgo';

    public const SUPERFICIES = [
        'vestibular' => 'Vestibular',
        'palatina_lingual' => 'Palatina / lingual',
        'mesial' => 'Mesial',
        'distal' => 'Distal',
        'oclusal_incisal' => 'Oclusal / incisal',
    ];

    public const ESTADOS = ['bueno' => 'Bueno', 'malo' => 'Malo', 'por_hacer' => 'Por hacer'];

    public function catalogo()
    {
        return $this->belongsTo(CatalogoHallazgo::class, 'catalogo_hallazgo_id');
    }

    /** Identidad del hallazgo para comparar versiones (sin ids). */
    public function clave(): string
    {
        return implode('|', [$this->pieza_fdi, $this->superficie ?? '-', $this->catalogo_hallazgo_id, $this->estado ?? '-']);
    }

    public function descripcion(): string
    {
        $donde = 'Pieza '.$this->pieza_fdi.($this->superficie ? ' · '.self::SUPERFICIES[$this->superficie] : '');

        return $donde.' · '.$this->catalogo->nombre.($this->estado ? ' ('.self::ESTADOS[$this->estado].')' : '');
    }
}
