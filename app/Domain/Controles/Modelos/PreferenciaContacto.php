<?php

namespace App\Domain\Controles\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;

/** Ley 29733: se consulta antes de todo envío. */
class PreferenciaContacto extends ModeloDeEmpresa
{
    protected $table = 'preferencia_contacto';

    protected $casts = ['acepta_recordatorios' => 'boolean', 'acepta_campanias' => 'boolean', 'revocado_en' => 'datetime'];

    public static function aceptaRecordatorios(int $pacienteId): bool
    {
        return static::where('paciente_id', $pacienteId)->value('acepta_recordatorios') ?? true;
    }

    /** Las campañas necesitan aceptación expresa: sin registro, no se envían. */
    public static function aceptaCampanias(int $pacienteId): bool
    {
        $p = static::where('paciente_id', $pacienteId)->first();

        return (bool) ($p?->acepta_campanias && ! $p->revocado_en);
    }
}
