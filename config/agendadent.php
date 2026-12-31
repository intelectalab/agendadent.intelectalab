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

    // Firma simulada (sin valor legal) fuera de local. Solo para un servidor de demostración.
    'firma_simulada' => (bool) env('FIRMA_SIMULADA', false),

    // Subdominios de cada cara del sistema. Si falta alguno, todo va en un solo dominio.
    'dominios' => [
        'comercial' => env('DOMINIO_COMERCIAL'),
        'app' => env('DOMINIO_APP'),
        'pacientes' => env('DOMINIO_PACIENTES'),
    ],

    // Correo al que llegan las consultas de la página comercial. Sin él, el botón no aparece.
    'contacto_comercial' => env('CONTACTO_COMERCIAL_CORREO'),

    // Zona horaria en la que se muestran y capturan las horas. Se guarda en UTC.
    'zona_horaria' => 'America/Lima',

    // Inventario: días antes del vencimiento en que un lote pasa a "por vencer".
    'inventario' => [
        'dias_alerta_vencimiento' => (int) env('INVENTARIO_DIAS_ALERTA', 60),
    ],

    // Copias de seguridad (php artisan agendadent:respaldo, programado a diario).
    'respaldos' => [
        'carpeta' => env('RESPALDOS_CARPETA', storage_path('app/respaldos')),
        'dias' => (int) env('RESPALDOS_DIAS', 14),
        'hora' => env('RESPALDOS_HORA', '02:30'),
        'pg_dump' => env('PG_DUMP', 'pg_dump'),
    ],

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

    // WhatsApp Business (Cloud API de Meta). Sin token ni número, todo se simula.
    // Las plantillas se crean y aprueban en el administrador de WhatsApp de Meta con
    // estos nombres y el texto sugerido en el README.
    'whatsapp' => [
        'token' => env('WHATSAPP_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),            // valida la firma de los avisos de entrega
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),        // lo pide Meta al registrar el webhook
        'version' => env('WHATSAPP_API_VERSION', 'v23.0'),
        'idioma' => env('WHATSAPP_IDIOMA', 'es'),
        'plantillas' => [
            'cita' => env('WHATSAPP_PLANTILLA_CITA', 'recordatorio_cita'),
            'control' => env('WHATSAPP_PLANTILLA_CONTROL', 'recordatorio_control'),
            'campania' => env('WHATSAPP_PLANTILLA_CAMPANIA', 'reactivacion_paciente'),
        ],
        'hora_envio' => '09:00',
    ],

    // Recordatorios de control: valores con los que nace la regla general de cada clínica.
    'controles' => [
        'meses_defecto' => 6,
        'dias_antelacion' => 15,
    ],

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
