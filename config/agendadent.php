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
