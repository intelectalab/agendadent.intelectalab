<?php

namespace App\Domain\Acceso\Acciones;

use App\Domain\Acceso\Modelos\Permiso;
use App\Domain\Acceso\Modelos\Rol;
use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Alta y cambios de usuarios del personal por el administrador de la empresa.
 * Regla de docs/convenciones.md §6: ningún usuario combina caja y acceso clínico,
 * salvo el odontólogo titular.
 */
class GestionarUsuario
{
    private const CLINICOS = ['ver_historia_clinica', 'registrar_atencion', 'firmar_acto_clinico'];

    private const CAJA = ['registrar_pagos', 'abrir_cerrar_caja'];

    /**
     * @param  array{nombre:string, correo:string, roles:list<int>, profesional:?array}  $datos
     * @return array{0: Usuario, 1: string} el usuario y su clave temporal, que se muestra una sola vez
     */
    public function crear(int $empresaId, array $datos): array
    {
        $roles = $this->validarRoles($datos['roles']);
        $clave = $this->claveTemporal();

        $licencia = $this->licencia($roles, $datos['licencia'] ?? 'completa');
        app(ControlarCuota::class)->verificarCupoDeLicencia($licencia);

        $usuario = DB::transaction(function () use ($empresaId, $datos, $roles, $clave, $licencia) {
            $usuario = new Usuario([
                'nombre' => $datos['nombre'],
                'correo' => Str::lower($datos['correo']),
                'clave_hash' => Hash::make($clave),
                'tipo_licencia' => $licencia,
                'debe_cambiar_clave' => true,
            ]);
            $usuario->empresa_id = $empresaId;
            $usuario->save();
            $usuario->roles()->sync($roles->pluck('id'));
            $this->vincularProfesional($usuario, $roles, $datos['profesional'] ?? null);

            return $usuario;
        });

        return [$usuario, $clave];
    }

    public function actualizar(Usuario $usuario, array $datos, Usuario $quienEdita): Usuario
    {
        $roles = $this->validarRoles($datos['roles']);
        if ($usuario->is($quienEdita) && (! $datos['activo'] || ! $roles->contains('codigo', 'admin'))) {
            throw ValidationException::withMessages(['roles' => 'No puedes quitarte el rol de administrador ni desactivar tu propia cuenta.']);
        }

        $cuotas = app(ControlarCuota::class);
        $cuotas->aplicarPendiente($usuario);
        $nueva = $this->licencia($roles, $datos['licencia'] ?? 'completa');
        $cambios = ['nombre' => $datos['nombre'], 'activo' => $datos['activo']];
        if ($nueva === 'temporal' && $usuario->tipo_licencia === 'completa') {
            // Bajar a temporal surte efecto el mes siguiente: lo que pagó este mes lo conserva (§16).
            $cambios += ['licencia_pendiente' => 'temporal', 'licencia_pendiente_desde' => now(config('agendadent.zona_horaria'))->addMonthNoOverflow()->format('Y-m')];
        } elseif ($nueva !== $usuario->tipo_licencia) {
            if ($datos['activo']) {
                $cuotas->verificarCupoDeLicencia($nueva, $usuario->id);
            }
            $cambios += ['tipo_licencia' => $nueva, 'licencia_pendiente' => null, 'licencia_pendiente_desde' => null];
        } else {
            $cambios += ['licencia_pendiente' => null, 'licencia_pendiente_desde' => null];
        }
        if ($datos['activo'] && ! $usuario->activo) {
            $cuotas->verificarCupoDeLicencia($cambios['tipo_licencia'] ?? $usuario->tipo_licencia, $usuario->id);
        }

        return DB::transaction(function () use ($usuario, $datos, $roles, $cambios) {
            $usuario->forceFill($cambios)->save();
            $usuario->roles()->sync($roles->pluck('id'));
            $this->vincularProfesional($usuario, $roles, $datos['profesional'] ?? null);
            if (! $datos['activo']) {
                // Cierra sus sesiones abiertas.
                DB::table('sessions')->where('user_id', $usuario->id)->delete();
            }

            return $usuario;
        });
    }

    public function restablecerClave(Usuario $usuario): string
    {
        $clave = $this->claveTemporal();
        $usuario->update(['clave_hash' => Hash::make($clave), 'debe_cambiar_clave' => true]);
        DB::table('sessions')->where('user_id', $usuario->id)->delete();

        return $clave;
    }

    public function quitarSegundoFactor(Usuario $usuario): void
    {
        $usuario->update(['segundo_factor_secreto' => null, 'segundo_factor_activado_en' => null]);
    }

    private function validarRoles(array $ids)
    {
        $roles = Rol::whereNull('empresa_id')->whereIn('id', $ids)->get();
        if ($roles->isEmpty()) {
            throw ValidationException::withMessages(['roles' => 'Asigna al menos un rol.']);
        }
        if (! $roles->contains('codigo', 'odontologo_titular')) {
            $permisos = Permiso::join('rol_permiso', 'rol_permiso.permiso_id', '=', 'permiso.id')
                ->whereIn('rol_permiso.rol_id', $roles->pluck('id'))->pluck('permiso.codigo');
            if ($permisos->intersect(self::CLINICOS)->isNotEmpty() && $permisos->intersect(self::CAJA)->isNotEmpty()) {
                throw ValidationException::withMessages(['roles' => 'Un mismo usuario no puede tener caja y acceso clínico, salvo el odontólogo titular.']);
            }
        }

        return $roles;
    }

    /** Solo un profesional puede ser temporal; el resto del personal usa licencia administrativa. */
    private function licencia($roles, string $pedida = 'completa'): string
    {
        $esOdontologo = $roles->pluck('codigo')->intersect(['odontologo_titular', 'odontologo_asociado'])->isNotEmpty();
        if (! $esOdontologo) {
            return $roles->contains('codigo', 'admin') ? 'completa' : 'administrativa';
        }

        return $pedida === 'temporal' ? 'temporal' : 'completa';
    }

    private function vincularProfesional(Usuario $usuario, $roles, ?array $datos): void
    {
        $esOdontologo = $roles->pluck('codigo')->intersect(['odontologo_titular', 'odontologo_asociado'])->isNotEmpty();
        if (! $esOdontologo) {
            return;
        }
        $profesional = $usuario->profesional();
        if (! $profesional && (! $datos || blank($datos['numero_colegiatura'] ?? null))) {
            throw ValidationException::withMessages(['profesional.numero_colegiatura' => 'Un odontólogo necesita su número de colegiatura.']);
        }
        $campos = array_filter([
            'tipo_documento' => $datos['tipo_documento'] ?? null,
            'numero_documento' => $datos['numero_documento'] ?? null,
            'nombres' => $datos['nombres'] ?? null,
            'apellidos' => $datos['apellidos'] ?? null,
            'numero_colegiatura' => $datos['numero_colegiatura'] ?? null,
            'especialidad' => $datos['especialidad'] ?? null,
        ], fn ($v) => filled($v));
        // El asociado genera comisiones; el titular no (modelo-datos, profesional.es_asociado).
        $campos['es_asociado'] = $roles->pluck('codigo')->contains('odontologo_asociado') && ! $roles->pluck('codigo')->contains('odontologo_titular');
        if ($profesional) {
            $profesional->update($campos);
        } else {
            Profesional::create($campos + ['usuario_id' => $usuario->id]);
        }
    }

    private function claveTemporal(): string
    {
        // Sin caracteres que se confunden al dictarla (0/O, 1/l/I).
        $alfabeto = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $clave = '';
        for ($i = 0; $i < 10; $i++) {
            $clave .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
        }

        return $clave;
    }
}
