<?php

namespace Database\Seeders;

use App\Domain\Acceso\Modelos\Permiso;
use App\Domain\Acceso\Modelos\Rol;
use Illuminate\Database\Seeder;

/**
 * Perfiles base y permisos de docs/convenciones.md §6. Por ahora solo los permisos
 * de las pantallas que existen; el resto de la matriz se agrega con cada módulo.
 *
 * Reglas de la matriz que se respetan aquí:
 *  - admin NO accede a contenido clínico;
 *  - recepción NO ve la historia clínica;
 *  - el asistente ve la historia en lectura, no registra ni firma.
 */
class RolesYPermisosSeeder extends Seeder
{
    public const PERMISOS = [
        'ver_pacientes' => 'Ver la lista y los datos administrativos de pacientes',
        'registrar_paciente' => 'Registrar pacientes',
        'ver_historia_clinica' => 'Ver la historia clínica',
        'registrar_atencion' => 'Registrar atenciones',
        'firmar_acto_clinico' => 'Firmar actos clínicos',
        'ver_auditoria_accesos' => 'Ver la auditoría de accesos',
    ];

    public const ROLES = [
        'admin' => ['Administrador', ['ver_pacientes', 'registrar_paciente', 'ver_auditoria_accesos']],
        'odontologo_titular' => ['Odontólogo titular', ['ver_pacientes', 'registrar_paciente', 'ver_historia_clinica', 'registrar_atencion', 'firmar_acto_clinico']],
        // Pendiente: la matriz limita al asociado a "sus pacientes"; falta definir la asignación.
        'odontologo_asociado' => ['Odontólogo asociado', ['ver_pacientes', 'ver_historia_clinica', 'registrar_atencion', 'firmar_acto_clinico']],
        'asistente' => ['Asistente', ['ver_pacientes', 'registrar_paciente', 'ver_historia_clinica']],
        'recepcion' => ['Recepción / caja', ['ver_pacientes', 'registrar_paciente']],
        'contador' => ['Contador', []],
    ];

    public function run(): void
    {
        foreach (self::PERMISOS as $codigo => $nombre) {
            Permiso::updateOrCreate(['codigo' => $codigo], ['nombre' => $nombre]);
        }

        foreach (self::ROLES as $codigo => [$nombre, $permisos]) {
            $rol = Rol::updateOrCreate(['empresa_id' => null, 'codigo' => $codigo], ['nombre' => $nombre]);
            $rol->permisos()->sync(Permiso::whereIn('codigo', $permisos)->pluck('id'));
        }
    }
}
