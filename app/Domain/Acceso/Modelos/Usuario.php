<?php

namespace App\Domain\Acceso\Modelos;

use App\Domain\Empresa\Modelos\Empresa;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Usuario del personal de la clínica. El paciente NO es un usuario (CLAUDE.md 2.10).
 *
 * Es la fuente de la empresa activa (CLAUDE.md 2.1), por eso no lleva el scope
 * global: se lee antes de que exista contexto de empresa. Ninguna pantalla lista
 * usuarios sin filtrar explícitamente por la empresa del usuario autenticado.
 */
class Usuario extends Authenticatable
{
    use HasUuids;

    protected $table = 'usuario';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['activo' => 'boolean', 'debe_cambiar_clave' => 'boolean', 'segundo_factor_activado_en' => 'datetime', 'ultimo_acceso_en' => 'datetime'];

    protected $hidden = ['clave_hash', 'segundo_factor_secreto', 'remember_token'];

    private ?array $permisosCache = null;

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getAuthPassword(): string
    {
        return $this->clave_hash;
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'usuario_rol');
    }

    /** El profesional vinculado, si este usuario es odontólogo. */
    public function profesional(): ?Profesional
    {
        return Profesional::where('usuario_id', $this->id)->first();
    }

    /** El rol controla QUÉ puede hacer; la licencia, CUÁNTO (CLAUDE.md 2.18). */
    public function tienePermiso(string $codigo): bool
    {
        $this->permisosCache ??= Permiso::query()
            ->join('rol_permiso', 'rol_permiso.permiso_id', '=', 'permiso.id')
            ->join('usuario_rol', 'usuario_rol.rol_id', '=', 'rol_permiso.rol_id')
            ->where('usuario_rol.usuario_id', $this->id)
            ->pluck('permiso.codigo')->unique()->values()->all();

        return in_array($codigo, $this->permisosCache, true);
    }

    /** Roles con acceso clínico y el administrador usan segundo factor (docs/convenciones.md §6). */
    public function requiereSegundoFactor(): bool
    {
        return $this->tienePermiso('ver_historia_clinica') || $this->tienePermiso('gestionar_usuarios');
    }

    public function nombreRoles(): string
    {
        return $this->roles->pluck('nombre')->join(', ');
    }
}
