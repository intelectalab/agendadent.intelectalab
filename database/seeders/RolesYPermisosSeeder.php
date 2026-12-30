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
        'registrar_gastos' => 'Registrar gastos',
        'ver_gastos' => 'Ver gastos y su comparación por periodo',
        'gestionar_inventario' => 'Gestionar inventario',
        'ver_dashboard' => 'Ver el dashboard gerencial',
        'gestionar_controles' => 'Trabajar la lista de controles por vencer',
        'gestionar_laboratorio' => 'Gestionar órdenes de laboratorio',
        'gestionar_esterilizacion' => 'Registrar ciclos de esterilización y controles',
        'ver_comisiones' => 'Ver comisiones, liquidaciones y margen',
        'gestionar_campanias' => 'Armar y enviar campañas de reactivación',
        'gestionar_formularios' => 'Administrar formularios de admisión',
        'gestionar_campos' => 'Administrar campos propios de la clínica',
        'importar_pacientes' => 'Importar pacientes desde Excel',
    ];

    public const ROLES = [
        'admin' => ['Administrador', ['gestionar_laboratorio', 'gestionar_esterilizacion', 'ver_comisiones', 'gestionar_campanias', 'gestionar_formularios', 'gestionar_campos', 'importar_pacientes', 'registrar_gastos', 'ver_gastos', 'gestionar_inventario', 'ver_dashboard', 'gestionar_controles', 'gestionar_plantillas', 'ver_planes', 'aceptar_plan', 'registrar_pagos', 'abrir_cerrar_caja', 'ver_cierres_caja', 'gestionar_servicios', 'ver_reportes', 'gestionar_usuarios', 'ver_agenda', 'gestionar_citas', 'marcar_llegada', 'ver_pacientes', 'registrar_paciente', 'ver_auditoria_accesos']],
        'odontologo_titular' => ['Odontólogo titular', ['gestionar_laboratorio', 'gestionar_esterilizacion', 'ver_comisiones', 'gestionar_campanias', 'gestionar_formularios', 'registrar_gastos', 'ver_gastos', 'ver_dashboard', 'gestionar_controles', 'registrar_consentimiento', 'emitir_receta', 'gestionar_plantillas', 'ver_planes', 'crear_plan', 'aceptar_plan', 'ver_cierres_caja', 'gestionar_servicios', 'ver_reportes', 'ver_agenda', 'gestionar_citas', 'marcar_llegada', 'ver_pacientes', 'registrar_paciente', 'ver_historia_clinica', 'registrar_atencion', 'firmar_acto_clinico']],
        // Pendiente: la matriz limita al asociado a "sus pacientes"; falta definir la asignación.
        'odontologo_asociado' => ['Odontólogo asociado', ['gestionar_laboratorio', 'registrar_consentimiento', 'emitir_receta', 'ver_planes', 'crear_plan', 'ver_agenda', 'gestionar_citas', 'marcar_llegada', 'ver_pacientes', 'ver_historia_clinica', 'registrar_atencion', 'firmar_acto_clinico']],
        'asistente' => ['Asistente', ['gestionar_esterilizacion', 'gestionar_inventario', 'registrar_consentimiento', 'ver_agenda', 'gestionar_citas', 'marcar_llegada', 'ver_pacientes', 'registrar_paciente', 'ver_historia_clinica']],
        'recepcion' => ['Recepción / caja', ['gestionar_laboratorio', 'gestionar_campanias', 'registrar_gastos', 'gestionar_controles', 'ver_planes', 'crear_plan', 'aceptar_plan', 'registrar_pagos', 'abrir_cerrar_caja', 'ver_cierres_caja', 'ver_agenda', 'gestionar_citas', 'marcar_llegada', 'ver_pacientes', 'registrar_paciente']],
        'contador' => ['Contador', ['ver_comisiones', 'ver_gastos', 'ver_cierres_caja', 'ver_reportes']],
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
