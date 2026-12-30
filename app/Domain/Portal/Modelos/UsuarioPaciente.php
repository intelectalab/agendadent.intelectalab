<?php

namespace App\Domain\Portal\Modelos;

use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\PerteneceAEmpresa;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Cuenta del portal. No es un usuario del personal y no comparte roles con él (CLAUDE.md 2.10). */
class UsuarioPaciente extends Authenticatable
{
    use PerteneceAEmpresa;

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    protected $table = 'usuario_paciente';

    protected $guarded = ['id', 'empresa_id'];

    protected $hidden = ['clave_hash', 'token_activacion', 'remember_token'];

    protected $casts = ['activo' => 'boolean', 'ultimo_acceso_en' => 'datetime', 'token_vence_en' => 'datetime'];

    public function getAuthPasswordName(): string
    {
        return 'clave_hash';
    }

    public function paciente()
    {
        return $this->belongsTo(Paciente::class);
    }
}
