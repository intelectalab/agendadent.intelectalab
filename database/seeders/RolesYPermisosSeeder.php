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
        'ver_agenda' => 'Ver la agenda',
        'gestionar_citas' => 'Crear, mover y cancelar citas',
        'marcar_llegada' => 'Marcar llegada y paso a sillón',
        'ver_pacientes' => 'Ver la lista y los datos administrativos de pacientes',
        'registrar_paciente' => 'Registrar pacientes',
        'ver_historia_clinica' => 'Ver la historia clínica',
        'registrar_atencion' => 'Registrar atenciones',
        'firmar_acto_clinico' => 'Firmar actos clínicos',
        'ver_auditoria_accesos' => 'Ver la auditoría de accesos',
        'ver_planes' => 'Ver planes de tratamiento, cuotas y pagos',
        'crear_plan' => 'Crear plan de tratamiento',
        'aceptar_plan' => 'Aceptar plan y generar cuotas',
        'registrar_pagos' => 'Registrar pagos',
        'abrir_cerrar_caja' => 'Abrir y cerrar caja',
        'ver_cierres_caja' => 'Ver historial de cierres y descuadres',
        'gestionar_servicios' => 'Administrar servicios y precios',
        'ver_reportes' => 'Ver reportes de producción y cobranza',
        'gestionar_usuarios' => 'Gestionar usuarios y roles',
        'registrar_consentimiento' => 'Registrar consentimientos firmados',
        'emitir_receta' => 'Emitir receta',
        'gestionar_plantillas' => 'Administrar los textos de consentimiento',
    ];

    public const ROLES = [
        'admin' => ['Administrador', ['gestionar_plantillas', 'ver_planes', 'aceptar_plan', 'registrar_pagos', 'abrir_cerrar_caja', 'ver_cierres_caja', 'gestionar_servicios', 'ver_reportes', 'gestionar_usuarios', 'ver_agenda', 'gestionar_citas', 'marcar_llegada', 'ver_pacientes', 'registrar_paciente', 'ver_auditoria_accesos']],
        'odontologo_titular' => ['Odontólogo titular', ['registrar_consentimiento', 'emitir_receta', 'gestionar_plantillas', 'ver_planes', 'crear_plan', 'aceptar_plan', 'ver_cierres_caja', 'gestionar_servicios', 'ver_reportes', 'ver_agenda', 'gestionar_citas', 'marcar_llegada', 'ver_pacientes', 'registrar_paciente', 'ver_historia_clinica', 'registrar_atencion', 'firmar_acto_clinico']],
        // Pendiente: la matriz limita al asociado a "sus pacientes"; falta definir la asignación.
        'odontologo_asociado' => ['Odontólogo asociado', ['registrar_consentimiento', 'emitir_receta', 'ver_planes', 'crear_plan', 'ver_agenda', 'gestionar_citas', 'marcar_llegada', 'ver_pacientes', 'ver_historia_clinica', 'registrar_atencion', 'firmar_acto_clinico']],
        'asistente' => ['Asistente', ['registrar_consentimiento', 'ver_agenda', 'gestionar_citas', 'marcar_llegada', 'ver_pacientes', 'registrar_paciente', 'ver_historia_clinica']],
        'recepcion' => ['Recepción / caja', ['ver_planes', 'crear_plan', 'aceptar_plan', 'registrar_pagos', 'abrir_cerrar_caja', 'ver_cierres_caja', 'ver_agenda', 'gestionar_citas', 'marcar_llegada', 'ver_pacientes', 'registrar_paciente']],
        'contador' => ['Contador', ['ver_cierres_caja', 'ver_reportes']],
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
