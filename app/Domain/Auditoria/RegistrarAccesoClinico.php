<?php

namespace App\Domain\Auditoria;

use App\Domain\Acceso\Modelos\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * CLAUDE.md 2.13: todo acceso a historia clínica se registra (quién, cuándo, qué
 * paciente, desde dónde). La tabla es append-only por trigger.
 */
class RegistrarAccesoClinico
{
    public function __construct(private Request $request) {}

    public function registrar(Usuario $usuario, int $pacienteId, string $accion, string $recurso): void
    {
        DB::table('auditoria_acceso')->insert([
            'empresa_id' => $usuario->empresa_id,
            'usuario_id' => $usuario->id,
            'paciente_id' => $pacienteId,
            'accion' => $accion,
            'recurso' => $recurso,
            'ip' => $this->request->ip(),
            'agente_usuario' => substr((string) $this->request->userAgent(), 0, 255),
            'ocurrido_en' => now(),
        ]);
    }
}
