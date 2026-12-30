<?php

namespace App\Domain\Mensajeria\Modelos;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class MensajeEnviado extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'mensaje_enviado';

    protected $casts = ['variables' => 'array', 'enviado_en' => 'datetime'];

    public const ESTADOS = ['encolado' => 'En cola', 'enviado' => 'Enviado', 'entregado' => 'Entregado', 'leido' => 'Leído', 'fallido' => 'Falló'];

    public const ORIGENES = ['cita' => 'Recordatorio de cita', 'control' => 'Recordatorio de control', 'campania' => 'Campaña', 'cobranza' => 'Cobranza'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function paciente()
    {
        return $this->belongsTo(Paciente::class);
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class);
    }
}
