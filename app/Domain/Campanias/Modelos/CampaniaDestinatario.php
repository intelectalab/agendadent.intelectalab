<?php

namespace App\Domain\Campanias\Modelos;

use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ModeloDeEmpresa;

class CampaniaDestinatario extends ModeloDeEmpresa
{
    protected $table = 'campania_destinatario';

    protected $casts = ['enviado_en' => 'datetime'];

    public const ESTADOS = ['pendiente' => 'Por enviar', 'enviado' => 'Enviado', 'fallido' => 'Falló', 'respondio' => 'Respondió', 'agendo' => 'Agendó', 'excluido' => 'Excluido'];

    public const EXCLUSIONES = ['sin_consentimiento' => 'No aceptó recibir campañas', 'sin_celular' => 'Sin celular válido', 'ya_tiene_cita' => 'Ya tiene una cita próxima', 'manual' => 'Quitado a mano'];

    public function paciente()
    {
        return $this->belongsTo(Paciente::class);
    }

    public function cita()
    {
        return $this->belongsTo(Cita::class);
    }
}
