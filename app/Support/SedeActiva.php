<?php

namespace App\Support;

use App\Domain\Empresa\Modelos\Sede;

/**
 * Sede en la que trabaja el usuario.
 *
 * Pendiente (docs/modelo-datos.md §7, usuario_sede): cuando exista la asignación de
 * usuarios a sedes, aquí se leerá la sede elegida al iniciar sesión. Hoy se usa la
 * primera sede de la empresa. Todo el código pide la sede por aquí para cambiarlo
 * en un solo lugar.
 */
class SedeActiva
{
    public static function obtener(): ?Sede
    {
        return Sede::orderBy('id')->first();
    }

    public static function id(): ?int
    {
        return self::obtener()?->id;
    }
}
