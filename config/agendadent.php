<?php

/*
 * Configuración de negocio de AgendaDent. Nada de esto va escrito en el código.
 * Los valores null son DECISIÓN ABIERTA: el negocio aún no los define.
 */
return [

    // DECISIÓN ABIERTA (dueño del producto): límites comerciales de cada plan.
    // CLAUDE.md 2.18 y docs/modelo-datos.md §16. Se dejan en null a propósito.
    'planes' => [
        'consultorio' => [
            'licencias_completas' => null,
            'licencias_administrativas' => null,
            'licencias_temporales' => null,
            'cuota_mensual_temporal' => ['citas' => null, 'atenciones' => null, 'registros_caja' => null],
        ],
        'clinica' => [
            'licencias_completas' => null,
            'licencias_administrativas' => null,
            'licencias_temporales' => null,
            'cuota_mensual_temporal' => ['citas' => null, 'atenciones' => null, 'registros_caja' => null],
        ],
        'multisede' => [
            'licencias_completas' => null,
            'licencias_administrativas' => null,
            'licencias_temporales' => null,
            'cuota_mensual_temporal' => ['citas' => null, 'atenciones' => null, 'registros_caja' => null],
        ],
    ],

    // DECISIÓN ABIERTA (negocio): umbral por defecto del aviso "avance clínico supera
    // al financiero". Es configuración por empresa; este es solo el valor inicial.
    'umbral_avance_clinico_vs_financiero_pct' => null,

    // Vigencia de un link de pago (docs/modelo-datos.md §15: 72 horas por defecto).
    'solicitud_pago_vigencia_horas' => 72,

    // Zona horaria en la que se muestran y capturan las horas. Se guarda en UTC.
    'zona_horaria' => 'America/Lima',

    // Tipos de afectación al IGV que se pueden asignar a cada servicio (CLAUDE.md 2.8).
    // Códigos del catálogo 07 de SUNAT. La tasa NO se fija aquí: la aplica el emisor de
    // comprobantes. Antes de producción, confirmar la lista contra el catálogo vigente.
    'afectaciones_igv' => [
        '10' => 'Gravado',
        '20' => 'Exonerado',
        '30' => 'Inafecto',
    ],

    // Segundo factor obligatorio para roles clínicos y administrador. En el entorno
    // local de demostración se desactiva para no frenar la presentación; en
    // cualquier otro entorno está activo salvo que se apague explícitamente.
    'segundo_factor_obligatorio' => (bool) env('SEGUNDO_FACTOR_OBLIGATORIO', env('APP_ENV') !== 'local'),

    // Moneda en la que se muestran montos.
    'moneda' => 'S/',

    // Agenda: horario visible y duración de cada casillero, en minutos.
    'agenda' => [
        'hora_inicio' => 8,
        'hora_fin' => 20,
        'casillero_minutos' => 30,
        'duraciones' => [15, 30, 45, 60, 90, 120],
    ],

    // Cuentas de prueba que crea database/seeders/demo/ClinicasDemoSeeder.php.
    // Solo se muestran en la pantalla de inicio de sesión en el entorno local.
    'usuarios_demo' => [
        ['correo' => 'dra.ana@sonrisa.demo', 'rol' => 'Odontóloga titular', 'clinica' => 'Clínica Sonrisa'],
        ['correo' => 'recepcion@sonrisa.demo', 'rol' => 'Recepción', 'clinica' => 'Clínica Sonrisa'],
        ['correo' => 'admin@sonrisa.demo', 'rol' => 'Administrador', 'clinica' => 'Clínica Sonrisa'],
        ['correo' => 'dr.carlos@norte.demo', 'rol' => 'Odontólogo titular', 'clinica' => 'Dental Norte'],
    ],
    'clave_demo' => 'demo1234',
];
