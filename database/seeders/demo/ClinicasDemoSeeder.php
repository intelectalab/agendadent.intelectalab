<?php

namespace Database\Seeders\Demo;

use App\Domain\Acceso\Modelos\Rol;
use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Agenda\Modelos\Sillon;
use App\Domain\Caja\Acciones\OperarCaja;
use App\Domain\Catalogos\Modelos\Servicio;
use App\Domain\Consentimientos\Modelos\PlantillaConsentimiento;
use App\Domain\Recetas\Acciones\GestionarReceta;
use App\Domain\Cobranza\Acciones\AceptarPlan;
use App\Domain\Cobranza\Acciones\GuardarPlan;
use App\Domain\Cobranza\Acciones\RegistrarPago;
use Carbon\CarbonImmutable;
use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Empresa\Modelos\Empresa;
use App\Domain\Empresa\Modelos\Sede;
use App\Domain\HistoriaClinica\Acciones\FirmarAtencion;
use App\Domain\HistoriaClinica\Acciones\GuardarAtencion;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Domain\Pacientes\Acciones\RegistrarPaciente;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Datos FICTICIOS para demostración en local. Nunca corre en producción.
 * Los números de colegiatura son de prueba (COP-DEMO-…), no reales.
 */
class ClinicasDemoSeeder extends Seeder
{
    public function run(RegistrarPaciente $registrar, GuardarAtencion $guardar, FirmarAtencion $firmar, ContextoEmpresa $contexto): void
    {
        $this->call([\Database\Seeders\Catalogos\CatalogoPiezaFdiSeeder::class, RolesYPermisosSeeder::class]);
        $clave = Hash::make(config('agendadent.clave_demo'));
        $this->catalogoDeHallazgosDePrueba();

        $clinicas = [
            [
                'ruc' => '20999999901', 'razon_social' => 'Clínica Dental Sonrisa S.A.C. (demo)', 'nombre_comercial' => 'Clínica Sonrisa (demo)',
                'usuarios' => [
                    ['dra.ana@sonrisa.demo', 'Dra. Ana Torres', 'odontologo_titular', ['DNI', '40000101', 'Ana', 'Torres Vílchez', 'COP-DEMO-001', 'Odontología general']],
                    ['dr.luis@sonrisa.demo', 'Dr. Luis Herrera', 'odontologo_asociado', ['DNI', '40000102', 'Luis', 'Herrera Campos', 'COP-DEMO-003', 'Ortodoncia']],
                    ['recepcion@sonrisa.demo', 'Rocío Salas', 'recepcion', null],
                    ['asistente@sonrisa.demo', 'Kelly Ramos', 'asistente', null],
                    ['admin@sonrisa.demo', 'Martín Paz', 'admin', null],
                ],
                'pacientes' => [
                    ['DNI', '70000001', 'María Elena', 'Quispe', 'Huamán', '1988-03-14', 'F', '987 654 321'],
                    ['DNI', '70000002', 'Jorge Luis', 'Ramírez', 'Torres', '1975-11-02', 'M', '965 112 430'],
                    ['CE', '001234567', 'Valentina', 'Rossi', null, '1992-07-21', 'F', '944 300 118'],
                ],
            ],
            [
                'ruc' => '20999999902', 'razon_social' => 'Centro Odontológico Norte E.I.R.L. (demo)', 'nombre_comercial' => 'Dental Norte (demo)',
                'usuarios' => [
                    ['dr.carlos@norte.demo', 'Dr. Carlos Medina', 'odontologo_titular', ['DNI', '40000201', 'Carlos', 'Medina Soto', 'COP-DEMO-002', 'Odontología general']],
                ],
                'pacientes' => [
                    ['DNI', '70000011', 'Carlos Alberto', 'Mendoza', 'Rojas', '1981-05-30', 'M', '912 004 556'],
                    ['DNI', '70000012', 'Lucía', 'Flores', 'Paredes', '2012-09-09', 'F', null],
                ],
            ],
        ];

        foreach ($clinicas as $datos) {
            $empresa = Empresa::firstOrCreate(['ruc' => $datos['ruc']], [
                'razon_social' => $datos['razon_social'], 'nombre_comercial' => $datos['nombre_comercial'], 'plan' => 'clinica',
            ]);

            $contexto->ejecutarComo($empresa->id, function () use ($datos, $empresa, $clave, $registrar, $guardar, $firmar) {
                $sede = Sede::firstOrCreate(['nombre' => 'Sede principal'], ['direccion' => 'Lima']);
                foreach (['Sillón 1', 'Sillón 2'] as $nombreSillon) {
                    Sillon::firstOrCreate(['sede_id' => $sede->id, 'nombre' => $nombreSillon]);
                }

                $primerOdontologo = null;
                foreach ($datos['usuarios'] as [$correo, $nombre, $rol, $prof]) {
                    $usuario = Usuario::where('correo', $correo)->first() ?? tap(new Usuario(['nombre' => $nombre, 'correo' => $correo, 'clave_hash' => $clave]), function ($u) use ($empresa, $rol) {
                        $u->empresa_id = $empresa->id;
                        $u->tipo_licencia = str_starts_with($rol, 'odontologo') ? 'completa' : 'administrativa';
                        $u->save();
                    });
                    $usuario->roles()->syncWithoutDetaching([Rol::whereNull('empresa_id')->where('codigo', $rol)->value('id')]);

                    if ($prof) {
                        [$tipo, $doc, $nombres, $apellidos, $cop, $esp] = $prof;
                        Profesional::firstOrCreate(['numero_documento' => $doc], [
                            'usuario_id' => $usuario->id, 'tipo_documento' => $tipo, 'nombres' => $nombres,
                            'apellidos' => $apellidos, 'numero_colegiatura' => $cop, 'especialidad' => $esp, 'es_asociado' => $rol === 'odontologo_asociado',
                        ]);
                        $primerOdontologo ??= $usuario;
                    }
                }

                foreach ($datos['pacientes'] as [$tipo, $doc, $nombres, $paterno, $materno, $nacimiento, $sexo, $telefono]) {
                    if (Paciente::where('numero_documento', $doc)->exists()) {
                        continue;
                    }
                    $paciente = $registrar->ejecutar([
                        'tipo_documento' => $tipo, 'numero_documento' => $doc, 'nombres' => $nombres,
                        'apellido_paterno' => $paterno, 'apellido_materno' => $materno,
                        'fecha_nacimiento' => $nacimiento, 'sexo' => $sexo, 'telefono' => $telefono,
                    ] + ($paterno === 'Flores' ? ['apoderado_nombres' => 'Rosa Paredes Vega', 'apoderado_documento' => '41000022'] : []));

                    // Una atención firmada de ejemplo para la primera paciente de cada clínica.
                    if ($primerOdontologo && $paciente->is(Paciente::orderBy('id')->first())) {
                        $atencion = $guardar->crear($paciente->historiaClinica, $primerOdontologo->profesional(), [
                            'tipo' => 'primera_vez',
                            'motivo_consulta' => 'Dolor al masticar en el lado derecho desde hace dos semanas.',
                            'anamnesis' => 'Niega alergias conocidas. Última visita al odontólogo hace dos años.',
                            'examen' => 'Higiene oral regular. Se observa lesión cariosa en sector posterior derecho.',
                            'plan_terapeutico' => 'Radiografía periapical y restauración. Control en dos semanas.',
                        ]);
                        $this->odontogramaInicial($atencion);
                        $this->periodontogramaDeEjemplo($atencion);
                        $firmar->ejecutar($atencion, $primerOdontologo);
                        $recetas = app(GestionarReceta::class);
                        $receta = $recetas->crear($atencion, $primerOdontologo, [
                            'indicaciones_generales' => 'Evitar alimentos duros por 24 horas. Volver si el dolor aumenta.',
                            'items' => [['denominacion' => 'Ibuprofeno 400 mg tabletas', 'dosis' => '1 tableta', 'frecuencia' => 'Cada 8 horas', 'duracion' => '3 días', 'indicaciones' => 'Tomar después de las comidas.']],
                        ]);
                        $recetas->firmar($receta, $primerOdontologo);
                    }
                }

                $this->plantillasDeConsentimiento();
                if ($primerOdontologo) {
                    $this->citasDeHoy($primerOdontologo);
                    $this->serviciosYPlanes($primerOdontologo, $datos['usuarios']);
                }
            });
        }
    }

    /** Un día de agenda de ejemplo, relativo a la fecha en que se siembra. */
    private function citasDeHoy(Usuario $creador): void
    {
        if (Cita::exists()) {
            return;
        }
        $zona = config('agendadent.zona_horaria');
        $hoy = now($zona)->startOfDay();
        $profesional = $creador->profesional();
        $sillones = Sillon::orderBy('nombre')->get();
        $pacientes = Paciente::orderBy('id')->get();
        $plan = [
            // [día relativo, hora, minutos, sillón, paciente, estado, motivo]
            [0, '09:00', 45, 0, 0, 'atendida', 'Restauración'],
            [0, '10:00', 30, 0, 1, 'en_atencion', 'Control'],
            [0, '10:30', 30, 1, 2, 'en_sala_espera', 'Evaluación'],
            [0, '11:30', 60, 0, 0, 'confirmada', 'Endodoncia'],
            [0, '15:00', 30, 1, 1, 'programada', 'Profilaxis'],
            [0, '16:00', 30, 0, 2, 'cancelada', 'Control'],
            [1, '09:30', 30, 0, 1, 'programada', 'Control'],
            [1, '11:00', 60, 1, 0, 'programada', 'Evaluación de ortodoncia'],
        ];
        foreach ($plan as [$dia, $hora, $min, $s, $p, $estado, $motivo]) {
            if (! isset($sillones[$s], $pacientes[$p % $pacientes->count()])) {
                continue;
            }
            [$h, $m] = explode(':', $hora);
            $inicio = $hoy->copy()->addDays($dia)->setTime((int) $h, (int) $m)->utc();
            Cita::create([
                'sede_id' => $sillones[$s]->sede_id, 'sillon_id' => $sillones[$s]->id,
                'profesional_id' => $profesional->id, 'paciente_id' => $pacientes[$p % $pacientes->count()]->id,
                'inicia_en' => $inicio, 'termina_en' => $inicio->copy()->addMinutes($min),
                'estado' => $estado, 'motivo' => $motivo, 'creada_por_id' => $creador->id,
                // Llegadas en el pasado reciente, para que la sala de espera se vea real a cualquier hora.
                'llego_el' => match ($estado) {
                    'en_sala_espera' => now()->subMinutes(14),
                    'en_atencion' => now()->subMinutes(35),
                    'atendida' => $inicio->copy()->subMinutes(8),
                    default => null,
                },
                'paso_a_sillon_el' => match ($estado) {
                    'en_atencion' => now()->subMinutes(20),
                    'atendida' => $inicio->copy()->addMinutes(4),
                    default => null,
                },
                'motivo_cancelacion' => $estado === 'cancelada' ? 'El paciente pidió reprogramar.' : null,
            ]);
        }
    }

    /**
     * Catálogo de ejemplo y un caso de cobranza: un plan aceptado en cuotas con un
     * pago en efectivo dentro de una caja ya cerrada, y un plan en borrador.
     * Precios ficticios. La afectación al IGV es de ejemplo: cada clínica debe
     * configurarla con su contador.
     */
    private function serviciosYPlanes(Usuario $odontologo, array $usuarios): void
    {
        if (Servicio::exists()) {
            return;
        }
        $catalogo = [
            ['CON-01', 'Consulta y evaluación', 60, false],
            ['PRO-01', 'Profilaxis y destartraje', 120, false],
            ['RAD-01', 'Radiografía periapical', 25, true],
            ['RES-01', 'Restauración con resina', 150, true],
            ['END-01', 'Endodoncia unirradicular', 450, true],
            ['END-02', 'Endodoncia multirradicular', 650, true],
            ['EXO-01', 'Exodoncia simple', 120, true],
            ['COR-01', 'Corona de porcelana', 1200, true],
            ['BLA-01', 'Blanqueamiento dental', 500, false],
        ];
        $servicios = [];
        foreach ($catalogo as [$codigo, $nombre, $precio, $pieza]) {
            $servicios[$codigo] = Servicio::create([
                'codigo' => $codigo, 'nombre' => $nombre, 'precio_lista' => $precio,
                'tipo_afectacion_igv' => '10', 'requiere_pieza' => $pieza,
            ]);
        }

        $pacientes = Paciente::with('historiaClinica')->orderBy('id')->get();
        $guardar = app(GuardarPlan::class);
        $profesionalId = $odontologo->profesional()->id;

        $plan = $guardar->crear($pacientes[0]->historiaClinica, [
            'titulo' => 'Tratamiento de conducto y corona', 'observaciones' => null,
            'vigente_hasta' => null, 'profesional_id' => $profesionalId,
            'items' => [
                ['servicio_id' => $servicios['RAD-01']->id, 'pieza_fdi' => 46, 'cantidad' => 2, 'precio_unitario' => '25.00'],
                ['servicio_id' => $servicios['END-02']->id, 'pieza_fdi' => 46, 'cantidad' => 1, 'precio_unitario' => '650.00'],
                ['servicio_id' => $servicios['COR-01']->id, 'pieza_fdi' => 46, 'cantidad' => 1, 'precio_unitario' => '1200.00'],
            ],
        ], $odontologo);
        app(AceptarPlan::class)->ejecutar($plan, $plan->items()->pluck('id')->all(), 3, CarbonImmutable::now(config('agendadent.zona_horaria'))->subDays(10)->startOfDay());

        if (isset($pacientes[1])) {
            $guardar->crear($pacientes[1]->historiaClinica, [
                'titulo' => 'Rehabilitación sector posterior', 'observaciones' => 'Evaluar corona en 36 después de la endodoncia.',
                'vigente_hasta' => now()->addDays(30)->toDateString(), 'profesional_id' => $profesionalId,
                'items' => [
                    ['servicio_id' => $servicios['PRO-01']->id, 'pieza_fdi' => null, 'cantidad' => 1, 'precio_unitario' => '120.00'],
                    ['servicio_id' => $servicios['RES-01']->id, 'pieza_fdi' => 36, 'cantidad' => 1, 'precio_unitario' => '150.00'],
                    ['servicio_id' => $servicios['END-02']->id, 'pieza_fdi' => 36, 'cantidad' => 1, 'precio_unitario' => '650.00'],
                ],
            ], $odontologo);
        }

        $this->historialDeEjemplo($servicios, $odontologo);

        // Una caja ya cerrada con el pago de la primera cuota.
        $cajero = Usuario::whereHas('roles', fn ($q) => $q->where('codigo', 'recepcion'))->first() ?? $odontologo;
        $operar = app(OperarCaja::class);
        $sesion = $operar->abrir(Sede::orderBy('id')->value('id'), 100, $cajero);
        app(RegistrarPago::class)->ejecutar($pacientes[0], (float) $plan->cuotas()->first()->monto, 'efectivo', null, $cajero);
        $this->gastosDeEjemplo($cajero, $sesion->sede_id);
        $this->inventarioDeEjemplo($cajero, $sesion->sede_id);
        if (! app()->runningUnitTests()) {
            $this->gabineteDeEjemplo($sesion->sede_id, $cajero);
            $this->especialidadesDeEjemplo($odontologo);
        }
        $operar->cerrar($sesion, $sesion->montosSistema(), null, $cajero);
    }

    /**
     * Un año de actividad ficticia hacia atrás, para que el dashboard y los reportes
     * tengan historia: pacientes nuevos, presupuestos aceptados y pagados en cajas
     * cerradas, y cuatro semanas de citas atendidas. Usa las mismas acciones que la
     * app moviendo el reloj, así que respeta todas las reglas de la base de datos.
     */
    private function historialDeEjemplo(array $servicios, Usuario $titular): void
    {
        if (app()->runningUnitTests()) {
            return;  // las pruebas no necesitan un año de datos y correrían mucho más lento
        }
        $zona = config('agendadent.zona_horaria');
        $hoy = CarbonImmutable::now($zona)->startOfDay();
        $profesionales = Profesional::orderBy('id')->get();
        $sillones = Sillon::orderBy('nombre')->get();
        $sedeId = Sede::orderBy('id')->value('id');
        $cajero = Usuario::whereHas('roles', fn ($q) => $q->where('codigo', 'recepcion'))->first() ?? $titular;
        $registrar = app(RegistrarPaciente::class);
        $guardar = app(GuardarPlan::class);
        $operar = app(OperarCaja::class);
        $pagar = app(RegistrarPago::class);
        mt_srand(crc32(Empresa::query()->value('ruc')));

        $nombres = [['Rosa', 'F'], ['Pedro', 'M'], ['Carmen', 'F'], ['Luis', 'M'], ['Patricia', 'F'], ['Miguel', 'M'], ['Sofía', 'F'], ['Andrés', 'M'], ['Gabriela', 'F'], ['Diego', 'M'], ['Lucía', 'F'], ['Raúl', 'M'], ['Fiorella', 'F'], ['César', 'M'], ['Milagros', 'F'], ['Hugo', 'M']];
        $apellidos = ['Quispe', 'Flores', 'Sánchez', 'Rojas', 'Mamani', 'Huamán', 'Chávez', 'Vargas', 'Castillo', 'Gutiérrez', 'Ramos', 'Espinoza', 'Mendoza', 'Salazar', 'Paredes', 'Cárdenas'];
        $paquetes = [
            ['Profilaxis y control', [['PRO-01', null, 1], ['RAD-01', 11, 1]]],
            ['Restauraciones', [['RES-01', 16, 1], ['RES-01', 26, 1], ['RAD-01', 16, 1]]],
            ['Endodoncia y restauración', [['END-01', 21, 1], ['RES-01', 21, 1]]],
            ['Corona sobre endodoncia', [['END-02', 36, 1], ['COR-01', 36, 1]]],
            ['Blanqueamiento', [['PRO-01', null, 1], ['BLA-01', null, 1]]],
            ['Exodoncia', [['EXO-01', 48, 1], ['RAD-01', 48, 1]]],
        ];
        foreach (['PRO-01' => 6, 'BLA-01' => 6, 'RES-01' => 6, 'END-01' => 3, 'END-02' => 3, 'COR-01' => 12, 'EXO-01' => 1] as $codigo => $meses) {
            \App\Domain\Controles\Modelos\ReglaControl::create(['servicio_id' => $servicios[$codigo]->id, 'meses_hasta_control' => $meses]);
        }
        $base = (int) substr(Empresa::query()->value('ruc'), -2) * 1000;
        $doc = 71000000 + $base;

        try {
            for ($atras = 11; $atras >= 0; $atras--) {
                $mes = $hoy->subMonthsNoOverflow($atras)->startOfMonth();
                $tendencia = 1 + (11 - $atras) / 11;  // la clínica crece a lo largo del año
                $nuevos = (int) round(mt_rand(6, 9) * $tendencia * ($atras === 0 ? min(1, ($hoy->day - 2) / 30) : 1));
                for ($i = 0; $i < $nuevos; $i++) {
                    $dia = $mes->addDays(mt_rand(0, $atras === 0 ? max(0, $hoy->day - 3) : 26))->setTime(mt_rand(9, 18), mt_rand(0, 59));
                    CarbonImmutable::setTestNow($dia); \Illuminate\Support\Carbon::setTestNow($dia);
                    [$nombre, $sexo] = $nombres[mt_rand(0, count($nombres) - 1)];
                    $paciente = $registrar->ejecutar([
                        'tipo_documento' => 'DNI', 'numero_documento' => (string) ++$doc, 'nombres' => $nombre,
                        'apellido_paterno' => $apellidos[mt_rand(0, 15)], 'apellido_materno' => $apellidos[mt_rand(0, 15)],
                        'fecha_nacimiento' => $hoy->subYears(mt_rand(18, 70))->subDays(mt_rand(0, 300))->toDateString(),
                        'sexo' => $sexo, 'telefono' => '9'.mt_rand(10, 99).' '.mt_rand(100, 999).' '.mt_rand(100, 999),
                    ]);
                    // Muchos pacientes tienen una atención firmada: de ahí nace su próximo control.
                    if ($atras >= 2 && mt_rand(1, 100) <= 55) {
                        [$motivo, $codigo] = [['Limpieza y revisión general.', 'PRO-01'], ['Dolor al masticar.', 'RES-01'], ['Sensibilidad al frío.', 'RES-01'], ['Evaluación por dolor intenso.', 'END-01'], ['Desea aclarar sus dientes.', 'BLA-01']][mt_rand(0, 4)];
                        $atencion = app(GuardarAtencion::class)->crear($paciente->historiaClinica, $titular->profesional(), [
                            'tipo' => 'primera_vez', 'motivo_consulta' => $motivo, 'anamnesis' => null, 'examen' => null,
                            'plan_terapeutico' => null, 'servicio' => $servicios[$codigo]->uuid,
                        ]);
                        app(FirmarAtencion::class)->ejecutar($atencion, $titular);
                    }
                    if (mt_rand(1, 100) > 75) {
                        continue;  // no todos aceptan un presupuesto
                    }
                    [$titulo, $items] = $paquetes[mt_rand(0, count($paquetes) - 1)];
                    $plan = $guardar->crear($paciente->historiaClinica, [
                        'titulo' => $titulo, 'observaciones' => null, 'vigente_hasta' => null,
                        'profesional_id' => $profesionales[mt_rand(0, $profesionales->count() - 1)]->id,
                        'items' => array_map(fn ($it) => ['servicio_id' => $servicios[$it[0]]->id, 'pieza_fdi' => $it[1], 'cantidad' => $it[2], 'precio_unitario' => (string) $servicios[$it[0]]->precio_lista], $items),
                    ], $titular);
                    if (mt_rand(1, 100) > 80) {
                        continue;  // presentado y sin respuesta
                    }
                    $cuotas = $plan->items()->sum(DB::raw('precio_unitario * cantidad')) > 600 ? 3 : 1;
                    app(AceptarPlan::class)->ejecutar($plan, $plan->items()->pluck('id')->all(), $cuotas, $dia->startOfDay());

                    // Paga las cuotas que ya vencieron, en cajas de ese día (alguna se queda debiendo).
                    foreach ($plan->cuotas()->orderBy('numero')->get() as $cuota) {
                        $cobro = CarbonImmutable::parse($cuota->vence_el, $zona)->setTime(mt_rand(9, 18), mt_rand(0, 59));
                        if ($cobro->gte($hoy->subDays(3)) || mt_rand(1, 100) > 90) {
                            break;
                        }
                        CarbonImmutable::setTestNow($cobro); \Illuminate\Support\Carbon::setTestNow($cobro);
                        $sesion = $operar->abrir($sedeId, 100, $cajero);
                        $medio = ['efectivo', 'efectivo', 'tarjeta', 'billetera'][mt_rand(0, 3)];
                        $pagar->ejecutar($paciente, (float) $cuota->monto, $medio, null, $cajero);
                        $operar->cerrar($sesion, $sesion->montosSistema(), null, $cajero);
                    }
                }
            }

            // Algunos controles vencidos ya se avisaron.
            \App\Domain\Controles\Modelos\ControlProgramado::where('vence_el', '<', $hoy->toDateString())->where('estado', 'programado')->inRandomOrder()->limit(3)->get()
                ->each(fn ($c) => $c->update(['estado' => 'avisado', 'avisado_en' => $hoy->subDays(mt_rand(2, 9))->setTime(10, 15)->utc(), 'avisos' => mt_rand(1, 2)]));

            // Otros ya pasaron por recepción: unos se descartaron con motivo y otros agendaron.
            $motivosDescarte = ['No contesta después de varios intentos', 'Se atiende en otra clínica', 'Se mudó de ciudad'];
            \App\Domain\Controles\Modelos\ControlProgramado::where('vence_el', '<', $hoy->subDays(45)->toDateString())->where('estado', 'programado')->inRandomOrder()->limit(12)->get()
                ->each(fn ($c) => app(\App\Domain\Controles\Acciones\GestionarControles::class)->descartar($c, $motivosDescarte[mt_rand(0, 2)], $cajero));
            CarbonImmutable::setTestNow(); \Illuminate\Support\Carbon::setTestNow();
            $programar = app(\App\Domain\Agenda\Acciones\ProgramarCita::class);
            foreach (\App\Domain\Controles\Modelos\ControlProgramado::where('vence_el', '<', $hoy->toDateString())->where('estado', 'programado')->inRandomOrder()->limit(4)->get() as $i => $c) {
                $inicio = $hoy->addDays(3 + $i)->setTime(8, 0);
                $programar->crear([
                    'sillon_id' => $sillones[0]->id, 'profesional_id' => $profesionales[0]->id, 'paciente_id' => $c->paciente_id,
                    'inicia_en' => $inicio->utc(), 'termina_en' => $inicio->addMinutes(30)->utc(), 'motivo' => 'Control',
                ], $cajero);
            }

            // Cuatro semanas de agenda atendida, sin cruces de sillón ni de profesional.
            $pacientes = Paciente::orderBy('id')->pluck('id');
            $motivos = ['Control', 'Profilaxis', 'Restauración', 'Evaluación', 'Endodoncia', 'Blanqueamiento'];
            for ($d = 60; $d >= 2; $d--) {
                $dia = $hoy->subDays($d);
                if ($dia->dayOfWeekIso === 7) {
                    continue;
                }
                $cierre = $dia->dayOfWeekIso === 6 ? 13 : 19;
                foreach ($sillones->take($profesionales->count()) as $s => $sillon) {
                    $prof = $profesionales[$s % $profesionales->count()];
                    $t = $dia->setTime(mt_rand(8, 9), mt_rand(0, 1) * 30);
                    while ($t->hour < $cierre) {
                        $min = [30, 30, 45, 60, 90][mt_rand(0, 4)];
                        $pico = in_array($t->hour, [9, 10, 11, 16, 17, 18], true);
                        if (mt_rand(1, 100) <= ($pico ? 80 : 45)) {
                            $estado = mt_rand(1, 100) <= 9 ? 'no_asistio' : 'atendida';
                            Cita::create([
                                'sede_id' => $sillon->sede_id, 'sillon_id' => $sillon->id, 'profesional_id' => $prof->id,
                                'paciente_id' => $pacientes[mt_rand(0, $pacientes->count() - 1)],
                                'inicia_en' => $t->utc(), 'termina_en' => $t->addMinutes($min)->utc(),
                                'estado' => $estado, 'motivo' => $motivos[mt_rand(0, 5)], 'creada_por_id' => $cajero->id,
                                'llego_el' => $estado === 'atendida' ? $t->subMinutes(mt_rand(2, 15))->utc() : null,
                                'paso_a_sillon_el' => $estado === 'atendida' ? $t->addMinutes(mt_rand(0, 6))->utc() : null,
                            ]);
                        }
                        $t = $t->addMinutes($min);
                    }
                }
            }
        } finally {
            CarbonImmutable::setTestNow(); \Illuminate\Support\Carbon::setTestNow();
        }
        $this->laboratorioDeEjemplo($hoy, $sedeId, $titular);
        $this->esterilizacionDeEjemplo($hoy, $sedeId);
        $this->comisionesDeEjemplo($hoy, $titular);
        $this->campaniaDeEjemplo($hoy, $cajero);
        $this->portalDeEjemplo($hoy, $titular);
        $this->terceraTandaDeEjemplo($hoy, $sedeId, $titular);
    }

    /** Convenio, alternativas de presupuesto, gabinete con su stock, receta de insumos, lista de espera y campos propios. */
    private function terceraTandaDeEjemplo(CarbonImmutable $hoy, int $sedeId, Usuario $titular): void
    {
        // Convenio con una empresa: su lista rebaja algunos procedimientos.
        $lista = \App\Domain\Convenios\Modelos\ListaPrecio::create(['nombre' => 'Convenio Minera Andina 2026', 'tipo' => 'convenio_corporativo', 'vigente_desde' => $hoy->startOfYear()->toDateString(), 'activa' => true]);
        foreach (\App\Domain\Catalogos\Modelos\Servicio::whereIn('codigo', ['CON-01', 'PRO-01', 'RAD-01', 'RES-01', 'EXO-01'])->get() as $s) {
            $lista->items()->create(['servicio_id' => $s->id, 'precio' => round($s->precio_lista * 0.85, 2), 'descuento_max_porcentaje' => 5]);
        }
        $convenio = \App\Domain\Convenios\Modelos\Convenio::create(['nombre' => 'Minera Andina S.A.C.', 'tipo' => 'convenio_corporativo', 'lista_precio_id' => $lista->id, 'contacto' => 'Bienestar social', 'activo' => true]);
        Paciente::orderBy('id')->skip(4)->limit(3)->update(['convenio_id' => $convenio->id]);

        // Dos opciones para el mismo paciente: resina o corona.
        $plan = \App\Domain\Cobranza\Modelos\PlanTratamiento::whereIn('estado', ['borrador', 'presentado'])->with('items')->orderBy('id')->first();
        if ($plan) {
            $plan->update(['grupo_alternativas_id' => (string) \Illuminate\Support\Str::uuid(), 'etiqueta_alternativa' => 'Opción A · restauraciones']);
            $b = $plan->replicate(['uuid', 'aceptado_en', 'monto_total']);
            $b->fill(['etiqueta_alternativa' => 'Opción B · corona', 'version' => $plan->version + 1])->save();
            $corona = \App\Domain\Catalogos\Modelos\Servicio::where('codigo', 'COR-01')->first();
            $b->items()->create(['procedimiento_id' => $corona->id, 'pieza_fdi' => $plan->items->first()?->pieza_fdi ?? 36, 'cantidad' => 1, 'precio_unitario' => $corona->precio_lista, 'estado' => 'propuesto', 'sesiones_previstas' => 3]);
        }

        // Lista de espera: tres pacientes que quieren venir antes.
        $sinCita = Paciente::orderByDesc('id')->limit(3)->get();
        foreach ($sinCita as $i => $p) {
            \App\Domain\Agenda\Modelos\ListaEspera::create([
                'sede_id' => $sedeId, 'paciente_id' => $p->id, 'prioridad' => $i === 0 ? 'alta' : 'normal', 'turno' => ['cualquiera', 'manana', 'tarde'][$i],
                'servicio_id' => \App\Domain\Catalogos\Modelos\Servicio::where('codigo', ['EXO-01', 'PRO-01', 'RES-01'][$i])->value('id'),
                'disponible_desde' => $hoy->toDateString(), 'disponible_hasta' => $hoy->addDays(14 + $i * 7)->toDateString(),
                'notas' => ['Molestia al masticar', null, 'Solo después de las 4 pm'][$i], 'estado' => 'activa',
                'registrada_el' => $hoy->subDays(3 - $i)->setTime(10, 0)->utc(), 'registrada_por_id' => $titular->id,
            ]);
        }

        // Campos propios de la clínica.
        \App\Domain\Campos\Modelos\CampoPersonalizado::create(['ambito' => 'paciente', 'clave' => 'como_nos_conocio', 'etiqueta' => '¿Cómo nos conoció?', 'tipo' => 'seleccion', 'opciones' => ['Recomendación', 'Facebook', 'Instagram', 'Pasaba por aquí', 'Convenio'], 'orden' => 1, 'activo' => true]);
        \App\Domain\Campos\Modelos\CampoPersonalizado::create(['ambito' => 'atencion', 'clave' => 'escala_de_dolor', 'etiqueta' => 'Dolor referido (0 a 10)', 'tipo' => 'numero', 'orden' => 1, 'activo' => true]);

        // Suscripción vigente sin topes cargados: los números los pone el contrato.
        \App\Domain\Acceso\Modelos\Suscripcion::create(['plan' => 'clinica', 'vigente_desde' => $hoy->startOfYear()->toDateString(), 'estado' => 'activa']);
    }

    /** Formulario sugerido, una cuenta de portal para probar y dos solicitudes de cita. */
    private function portalDeEjemplo(CarbonImmutable $hoy, Usuario $titular): void
    {
        $form = \App\Domain\Formularios\Modelos\FormularioAdmision::create([
            'grupo' => (string) \Illuminate\Support\Str::uuid(), 'nombre' => 'Ficha de ingreso', 'version' => 1, 'activo' => true, 'en_portal' => true,
            'campos' => \App\Domain\Formularios\Modelos\FormularioAdmision::normalizar(\App\Domain\Formularios\Modelos\FormularioAdmision::SUGERIDO), 'creado_por_id' => $titular->id,
        ]);
        $pacientes = Paciente::orderBy('id')->limit(4)->get();
        $primero = $pacientes->first();
        $correo = 'paciente@'.(str_contains((string) Empresa::find(app(ContextoEmpresa::class)->empresaId())?->razon_social, 'Norte') ? 'norte' : 'sonrisa').'.demo';
        \App\Domain\Portal\Modelos\UsuarioPaciente::create(['paciente_id' => $primero->id, 'correo' => $correo, 'clave_hash' => \Illuminate\Support\Facades\Hash::make(config('agendadent.clave_demo')), 'activo' => true, 'invitado_por_id' => $titular->id]);
        $sedeId = Sede::orderBy('id')->value('id');
        foreach ($pacientes->slice(1, 2)->values() as $i => $p) {
            \App\Domain\Portal\Modelos\SolicitudCita::create(['sede_id' => $sedeId, 'paciente_id' => $p->id, 'motivo' => ['Limpieza y control', 'Me duele una muela'][$i], 'fecha_preferida' => $hoy->addDays(2 + $i), 'franja_preferida' => ['manana', 'tarde'][$i], 'estado' => 'pendiente', 'solicitada_en' => $hoy->subHours(5 - $i)->utc()]);
        }
        // Un formulario ya respondido con una alerta, para ver cómo se revisa.
        $p = $pacientes[3] ?? $primero;
        $resp = [];
        foreach ($form->campos as $j => $c) {
            $resp[$c['clave']] = match ($c['tipo']) { 'si_no' => $j === 1 ? 'si' : 'no', 'opciones' => $c['opciones'][0], 'parrafo' => 'Quiero hacerme una limpieza.', default => $j === 2 ? 'Penicilina' : '' };
        }
        \App\Domain\Formularios\Modelos\FormularioRespuesta::create(['formulario_id' => $form->id, 'version_formulario' => 1, 'campos' => $form->campos, 'paciente_id' => $p->id, 'respuestas' => $resp, 'tiene_alertas' => true, 'origen' => 'portal', 'completado_en' => $hoy->subDay()->setTime(20, 15)->utc()]);
    }

    /** La mitad de los pacientes aceptó campañas; una campaña enviada hace tres semanas. */
    private function campaniaDeEjemplo(CarbonImmutable $hoy, Usuario $cajero): void
    {
        foreach (Paciente::orderBy('id')->pluck('id') as $i => $id) {
            \App\Domain\Controles\Modelos\PreferenciaContacto::updateOrCreate(['paciente_id' => $id], ['acepta_recordatorios' => $i % 9 !== 0, 'acepta_campanias' => $i % 2 === 0]);
        }
        $campania = \App\Domain\Campanias\Modelos\Campania::create([
            'nombre' => 'Reactivación '.$hoy->subWeeks(3)->translatedFormat('F'), 'tipo' => 'reactivacion', 'canal' => 'whatsapp',
            'criterio' => ['meses_sin_venir' => 2, 'plan_no_aceptado' => true, 'tratamiento_pendiente' => true], 'plantilla_mensaje' => config('agendadent.whatsapp.plantillas.campania'),
            'estado' => 'borrador', 'creada_por_id' => $cajero->id,
        ]);
        app(\App\Domain\Campanias\Acciones\ArmarCampania::class)->armar($campania);
        $enviada = $hoy->subWeeks(3)->setTime(10, 0);
        $campania->update(['estado' => 'enviada', 'enviada_en' => $enviada->utc()]);
        foreach ($campania->destinatarios()->where('estado', 'pendiente')->get() as $n => $d) {
            $d->update(['estado' => ['enviado', 'enviado', 'respondio', 'enviado', 'fallido'][$n % 5], 'enviado_en' => $enviada->utc()]);
        }
    }

    /** Reglas de comisión, tratamientos ejecutados y una liquidación pagada del mes pasado. */
    private function comisionesDeEjemplo(CarbonImmutable $hoy, Usuario $titular): void
    {
        \App\Domain\Comisiones\Modelos\ReglaComision::create(['modo' => 'porcentaje', 'valor' => 35, 'base' => 'neto_total', 'devengue' => 'al_ejecutar', 'vigente_desde' => $hoy->subYears(2), 'creado_por_id' => $titular->id]);
        $corona = Servicio::where('codigo', 'COR-01')->value('id');
        if ($corona) {
            \App\Domain\Comisiones\Modelos\ReglaComision::create(['servicio_id' => $corona, 'modo' => 'porcentaje', 'valor' => 40, 'base' => 'neto_de_laboratorio', 'devengue' => 'al_cobrar', 'vigente_desde' => $hoy->subYears(2), 'creado_por_id' => $titular->id]);
        }
        DB::table('lote')->whereNull('costo_unitario')->update(['costo_unitario' => DB::raw('round((1 + random() * 20)::numeric, 2)')]);

        $profesionales = Profesional::orderBy('id')->get();
        $items = \App\Domain\Cobranza\Modelos\PlanItem::with('plan')->where('estado', 'aceptado')->whereHas('plan', fn ($q) => $q->whereNotNull('aceptado_en'))->orderBy('id')->get();
        foreach ($items as $n => $item) {
            if ($n % 5 > 2) {
                continue;  // algunos tratamientos siguen pendientes
            }
            $cuando = CarbonImmutable::parse($item->plan->aceptado_en)->addDays(3 + $n % 20);
            if ($cuando->gt($hoy)) {
                continue;
            }
            $prof = $profesionales[$n % $profesionales->count()];
            $item->update(['estado' => 'ejecutado', 'ejecutado_en' => $cuando->setTime(11, 0)->utc(), 'ejecutado_por_id' => $item->profesional_asignado_id ?? $prof->id]);
        }

        $calcular = app(\App\Domain\Comisiones\Acciones\CalcularComisiones::class);
        $finMesPasado = \Illuminate\Support\Carbon::parse($hoy->subMonthNoOverflow()->endOfMonth()->toDateString(), config('agendadent.zona_horaria'));
        foreach ($profesionales->where('es_asociado', true) as $asociado) {
            $lineas = $calcular->pendientes($asociado, $finMesPasado)->filter(fn ($l) => $l['regla']);
            if ($lineas->isEmpty()) {
                continue;
            }
            $liq = \App\Domain\Comisiones\Modelos\Liquidacion::create([
                'profesional_id' => $asociado->id, 'numero' => (int) \App\Domain\Comisiones\Modelos\Liquidacion::max('numero') + 1,
                'periodo_inicio' => $finMesPasado->copy()->startOfMonth()->toDateString(), 'periodo_fin' => $finMesPasado->toDateString(),
                'monto_total' => round($lineas->sum('pendiente'), 2), 'creado_por_id' => $titular->id,
            ]);
            foreach ($lineas as $l) {
                \App\Domain\Comisiones\Modelos\ComisionProfesional::create([
                    'profesional_id' => $asociado->id, 'plan_item_id' => $l['item']->id, 'regla_id' => $l['regla']->id, 'liquidacion_id' => $liq->id,
                    'modo' => $l['regla']->modo, 'valor_configurado' => $l['regla']->valor, 'base' => $l['regla']->base, 'devengue' => $l['regla']->devengue,
                    'monto_bruto' => $l['bruto'], 'costo_laboratorio' => $l['laboratorio'], 'costo_insumos' => $l['insumos'], 'fraccion_cobrada' => $l['fraccion'], 'monto_devengado' => $l['pendiente'],
                ]);
            }
            $liq->update(['estado' => 'pagada', 'pagada_en' => $hoy->startOfMonth()->addDays(4)->setTime(10, 0)->utc(), 'forma_pago' => 'transferencia']);
        }
    }

    /** Un autoclave con tres semanas de ciclos, controles, un ciclo no conforme y documentos por vencer. */
    private function esterilizacionDeEjemplo(CarbonImmutable $hoy, int $sedeId): void
    {
        $resp = Usuario::whereHas('roles', fn ($q) => $q->where('codigo', 'asistente'))->first() ?? Usuario::first();
        $equipo = \App\Domain\Esterilizacion\Modelos\Equipo::create([
            'sede_id' => $sedeId, 'nombre' => 'Autoclave 1', 'marca' => 'Ejemplo', 'modelo' => 'B-18', 'serie' => 'DEMO-0001', 'clase' => 'B',
            'ultima_calibracion_en' => $hoy->subMonths(11), 'proxima_calibracion_en' => $hoy->addDays(20), 'frecuencia_biologico_dias' => 7,
        ]);
        \App\Domain\Esterilizacion\Modelos\Mantenimiento::create(['equipo_id' => $equipo->id, 'tipo' => 'calibracion', 'realizado_el' => $hoy->subMonths(11), 'proxima_el' => $hoy->addDays(20), 'proveedor' => 'Servicio técnico de ejemplo', 'certificado' => 'CAL-DEMO-01', 'usuario_id' => $resp->id]);
        $atenciones = \App\Domain\HistoriaClinica\Modelos\Atencion::orderByDesc('id')->limit(30)->pluck('id')->all();
        $contenidos = ['Kit de examen', 'Kit de examen', 'Kit de profilaxis', 'Kit de operatoria', 'Fórceps y elevadores', 'Kit de endodoncia'];
        $n = 0; $usados = 0;
        for ($d = 21; $d >= 0; $d--) {
            $dia = $hoy->subDays($d);
            if ($dia->isSunday()) {
                continue;
            }
            foreach ([9, 15] as $hora) {
                $n++;
                $inicio = $dia->setTime($hora, 0);
                $resultado = $n === 7 ? 'no_conforme' : 'conforme';
                $ciclo = \App\Domain\Esterilizacion\Modelos\Ciclo::create([
                    'equipo_id' => $equipo->id, 'numero_ciclo' => $n, 'programa' => '134 °C envuelto', 'inicio_en' => $inicio->utc(), 'fin_en' => $inicio->addMinutes(48)->utc(),
                    'temperatura' => 134, 'presion' => 2.1, 'duracion_min' => 48, 'tipo_instrumental' => $hora === 9 ? 'Exploración y profilaxis' : 'Quirúrgico',
                    'resultado' => $resultado, 'responsable_id' => $resp->id,
                ]);
                \App\Domain\Esterilizacion\Modelos\ControlEsterilizacion::create(['ciclo_id' => $ciclo->id, 'equipo_id' => $equipo->id, 'tipo' => 'quimico_clase_4', 'resultado' => $resultado, 'realizado_en' => $inicio->addMinutes(50)->utc(), 'responsable_id' => $resp->id, 'observaciones' => $resultado === 'no_conforme' ? 'El indicador no viró. Se repitió el ciclo.' : null]);
                foreach (range(1, 4) as $i) {
                    $paquete = \App\Domain\Esterilizacion\Modelos\Paquete::create([
                        'ciclo_id' => $ciclo->id, 'codigo' => sprintf('E%d-%05d-%02d', $equipo->id, $n, $i), 'contenido' => $contenidos[($n + $i) % 6],
                        'esterilizado_en' => $inicio->addMinutes(48)->utc(), 'caduca_el' => $dia->addDays(30), 'estado' => $resultado === 'conforme' ? 'disponible' : 'descartado',
                    ]);
                    if ($resultado === 'conforme' && $d > 1 && $i <= 2 && $usados < count($atenciones)) {
                        $paquete->update(['estado' => 'usado', 'usado_en_atencion_id' => $atenciones[$usados++], 'usado_en' => $inicio->addHours(2)->utc(), 'usado_por_id' => $resp->id]);
                    }
                }
            }
            if ($dia->isMonday()) {
                \App\Domain\Esterilizacion\Modelos\ControlEsterilizacion::create(['equipo_id' => $equipo->id, 'tipo' => 'biologico', 'resultado' => 'conforme', 'realizado_en' => $dia->setTime(8, 30)->utc(), 'responsable_id' => $resp->id]);
            }
        }
        $profesional = Profesional::orderBy('id')->first();
        foreach ([
            ['licencia_ipen', null, 'IPEN-DEMO-123', $hoy->subYears(2)->addDays(18), 60, null],
            ['licencia_funcionamiento', null, 'LF-DEMO-456', $hoy->addYears(3), 60, null],
            ['categorizacion_renipress', null, 'RENIPRESS-DEMO', $hoy->addMonths(14), 90, null],
            ['colegiatura', null, $profesional?->numero_colegiatura, $hoy->addDays(12), 30, $profesional?->id],
            ['calibracion_autoclave', null, 'CAL-DEMO-01', $hoy->addDays(20), 30, null],
        ] as [$tipo, $desc, $ident, $vence, $alerta, $prof]) {
            \App\Domain\Esterilizacion\Modelos\DocumentoRegulatorio::create(['tipo' => $tipo, 'descripcion' => $desc, 'identificador' => $ident, 'vence_el' => $vence->addYears($tipo === 'licencia_ipen' ? 2 : 0), 'dias_alerta' => $alerta, 'profesional_id' => $prof]);
        }
    }

    /** Dos laboratorios ficticios con órdenes en distintos estados, un atraso y un reproceso. */
    private function laboratorioDeEjemplo(CarbonImmutable $hoy, int $sedeId, Usuario $titular): void
    {
        $labs = [
            \App\Domain\Laboratorio\Modelos\Laboratorio::create(['razon_social' => 'Laboratorio Dental Arte', 'ruc' => '20999000333', 'telefono' => '01 555 0101', 'contacto' => 'Jorge', 'dias_entrega_promedio' => 7]),
            \App\Domain\Laboratorio\Modelos\Laboratorio::create(['razon_social' => 'Cerámica Andina', 'ruc' => '20999000444', 'telefono' => '01 555 0202', 'contacto' => 'Milagros', 'dias_entrega_promedio' => 10]),
        ];
        $pacientes = Paciente::orderBy('id')->limit(8)->pluck('id');
        $filas = [
            // [lab, tipo, piezas, enviado hace, prometido +, recibido +, estado, costo]
            [0, 'corona_zirconio', '11', 40, 7, 6, 'instalada', 380], [0, 'corona_metal_porcelana', '36', 30, 7, 9, 'instalada', 220],
            [1, 'protesis_parcial_removible', null, 25, 10, 10, 'reenviada', 450], [1, 'protesis_parcial_removible', null, 12, 10, 8, 'recibida', 0],
            [0, 'ferula_descarga', null, 12, 7, null, 'enviada', 160], [1, 'carilla', '12, 22', 6, 10, null, 'en_proceso', 600],
            [0, 'corona_emax', '46', 3, 7, null, 'enviada', 420], [0, 'incrustacion', '26', 9, 7, 7, 'probada', 260],
        ];
        $anterior = null;
        foreach ($filas as $n => [$l, $tipo, $piezas, $hace, $plazo, $llego, $estado, $costo]) {
            $env = $hoy->subDays($hace);
            $orden = \App\Domain\Laboratorio\Modelos\OrdenLaboratorio::create([
                'sede_id' => $sedeId, 'laboratorio_id' => $labs[$l]->id, 'paciente_id' => $pacientes[$n % $pacientes->count()],
                'numero' => 'OL-'.str_pad((string) ($n + 1), 6, '0', STR_PAD_LEFT), 'tipo_trabajo' => $tipo, 'piezas_fdi' => $piezas,
                'especificaciones' => 'Según modelo y registro de mordida adjuntos.', 'color_vita' => 'A2',
                'enviado_el' => $env, 'prometido_para_el' => $env->addDays($plazo), 'recibido_el' => $llego !== null ? $env->addDays($llego) : null,
                'instalado_el' => $estado === 'instalada' ? $env->addDays($llego + 3) : null, 'estado' => $estado, 'costo' => $costo,
                'reenvio_de_id' => $estado === 'recibida' && $anterior ? $anterior->id : null, 'motivo_reenvio' => $estado === 'recibida' && $anterior ? 'Retenedor flojo' : null,
                'creado_por_id' => $titular->id,
            ]);
            foreach (array_values(array_unique(['enviada', $llego !== null ? 'recibida' : null, $estado])) as $i => $e) {
                if ($e) {
                    \App\Domain\Laboratorio\Modelos\OrdenLaboratorioEvento::create(['orden_id' => $orden->id, 'estado_anterior' => null, 'estado_nuevo' => $e, 'ocurrio_en' => $env->addDays($i * max(1, $llego ?? 1))->setTime(10, 0)->utc(), 'usuario_id' => $titular->id]);
                }
            }
            $anterior = $orden;
        }
    }

    /** Sondaje ficticio con una zona de bolsas en el sector posterior derecho. */
    private function periodontogramaDeEjemplo($atencion): void
    {
        $perio = \App\Domain\Periodoncia\Modelos\Periodontograma::create(['historia_clinica_id' => $atencion->historia_clinica_id, 'atencion_id' => $atencion->id]);
        mt_srand(188);
        foreach (array_merge(\App\Domain\Periodoncia\Modelos\Periodontograma::SUPERIOR, \App\Domain\Periodoncia\Modelos\Periodontograma::INFERIOR) as $p) {
            $ausente = in_array($p, [18, 28, 38, 48], true);
            $perio->piezas()->create(['pieza_fdi' => $p, 'ausente' => $ausente, 'movilidad' => in_array($p, [46, 47], true) ? 1 : 0, 'furca' => $p === 46 ? 1 : null]);
            if ($ausente) {
                continue;
            }
            foreach (['dv', 'v', 'mv', 'dl', 'l', 'ml'] as $s) {
                $zona = in_array($p, [16, 17, 46, 47], true);
                $ps = $zona ? mt_rand(4, 6) : mt_rand(1, 3);
                $perio->mediciones()->create(['pieza_fdi' => $p, 'sitio' => $s, 'profundidad_sondaje' => $ps, 'recesion' => $zona ? mt_rand(0, 2) : 0, 'sangrado' => $zona ? mt_rand(0, 1) === 1 : mt_rand(1, 10) === 1, 'placa' => mt_rand(1, 4) === 1]);
            }
        }
    }

    /** Textos de ejemplo. Antes de usarlos con pacientes reales, debe revisarlos el asesor legal. */
    private function plantillasDeConsentimiento(): void
    {
        if (PlantillaConsentimiento::exists()) {
            return;
        }
        $nota = "\n\n[Texto de ejemplo para demostración. La clínica debe reemplazarlo por el aprobado por su asesor legal.]";
        PlantillaConsentimiento::create(['tipo' => 'informado', 'titulo' => 'Consentimiento informado para tratamiento odontológico', 'version' => 'v1', 'activa' => true, 'texto' => <<<TXT
Yo, {paciente}, identificado(a) con {documento}, declaro que el profesional {profesional} (colegiatura {colegiatura}) me ha explicado en lenguaje claro el procedimiento de {procedimiento}, su objetivo, los beneficios esperados, los riesgos y molestias más frecuentes, las alternativas de tratamiento y las consecuencias de no realizarlo.

He tenido la oportunidad de hacer preguntas y han sido respondidas a mi satisfacción. Entiendo que puedo retirar este consentimiento en cualquier momento antes del procedimiento.

Por lo anterior, autorizo a {clinica} a realizar el procedimiento indicado.

Fecha: {fecha}
TXT.$nota]);
        PlantillaConsentimiento::create(['tipo' => 'tratamiento_datos', 'titulo' => 'Autorización de tratamiento de datos personales', 'version' => 'v1', 'activa' => true, 'texto' => <<<TXT
Yo, {paciente}, identificado(a) con {documento}, autorizo a {clinica} a tratar mis datos personales y de salud con la finalidad de brindarme atención odontológica, gestionar mis citas y pagos, y cumplir sus obligaciones legales de conservación de la historia clínica.

He sido informado de que puedo ejercer mis derechos de acceso, rectificación, cancelación y oposición dirigiéndome a la clínica.

Fecha: {fecha}
TXT.$nota]);
    }

    /**
     * Catálogo de hallazgos SOLO PARA PROBAR la pantalla, mientras no se cargue el de
     * la NTS 188. Códigos DEMO-*, sin siglas y con la norma marcada como no normativa.
     * Si el catálogo oficial ya está cargado, no se agrega nada.
     */
    private function catalogoDeHallazgosDePrueba(): void
    {
        if (DB::table('catalogo_hallazgo')->where('codigo', 'not like', 'DEMO-%')->exists()) {
            return;
        }
        $items = [
            ['Caries', 'rojo', 'superficie'], ['Restauración', 'azul', 'superficie'], ['Restauración defectuosa', 'rojo', 'superficie'],
            ['Sellante', 'azul', 'superficie'], ['Fractura', 'rojo', 'pieza'], ['Pieza ausente', 'azul', 'pieza'],
            ['Corona', 'azul', 'pieza'], ['Endodoncia', 'azul', 'pieza'], ['Extracción indicada', 'rojo', 'pieza'],
        ];
        foreach ($items as $i => [$nombre, $color, $ambito]) {
            DB::table('catalogo_hallazgo')->updateOrInsert(
                ['codigo' => sprintf('DEMO-%02d', $i + 1), 'vigente_desde' => '2026-01-01'],
                ['nombre' => $nombre, 'color' => $color, 'ambito' => $ambito, 'sigla' => null, 'norma' => 'Catálogo básico (se reemplaza por el oficial)'],
            );
        }
    }

    private function odontogramaInicial($atencion): void
    {
        $gestion = app(\App\Domain\Odontograma\Acciones\GestionarOdontograma::class);
        $odontograma = $gestion->iniciar($atencion, 'permanente');
        $id = fn ($nombre) => DB::table('catalogo_hallazgo')->where('codigo', 'like', 'DEMO-%')->where('nombre', $nombre)->value('id');
        foreach ([
            [46, 'oclusal_incisal', 'Caries'], [46, 'distal', 'Caries'], [47, 'oclusal_incisal', 'Restauración'],
            [16, 'oclusal_incisal', 'Restauración'], [15, 'mesial', 'Caries'], [26, 'oclusal_incisal', 'Sellante'],
            [18, null, 'Pieza ausente'], [36, null, 'Corona'], [24, 'vestibular', 'Restauración defectuosa'],
        ] as [$pieza, $superficie, $nombre]) {
            if ($catalogo = $id($nombre)) {
                $gestion->agregar($odontograma, ['pieza_fdi' => $pieza, 'superficie' => $superficie, 'catalogo_hallazgo_id' => $catalogo]);
            }
        }
    }

    /** Gastos de este mes y del anterior, para que la comparación tenga datos. */
    private function gastosDeEjemplo(Usuario $cajero, int $sedeId): void
    {
        \App\Domain\Gastos\Modelos\CategoriaGasto::asegurarSemilla();
        $cat = fn ($n) => \App\Domain\Gastos\Modelos\CategoriaGasto::where('nombre', $n)->value('id');
        $registrar = app(\App\Domain\Gastos\Acciones\RegistrarGasto::class);
        $zona = config('agendadent.zona_horaria');
        $hoy = now($zona);
        $mesPasado = $hoy->copy()->subMonthNoOverflow();
        $dia = fn ($m, $d) => $m->copy()->day(min($d, $m->daysInMonth))->min($hoy)->toDateString();
        foreach ([
            [$mesPasado, 2, 'Alquiler', 'Inmobiliaria Los Olivos S.A.C.', '20999000111', 'factura', 2500, 0, 'transferencia'],
            [$mesPasado, 8, 'Insumos odontológicos', 'Dental Import Perú S.A.C.', '20999000222', 'factura', 610, 0, 'transferencia'],
            [$mesPasado, 15, 'Laboratorio', 'Laboratorio Dental Arte', '20999000333', 'boleta', 480, 0, 'transferencia'],
            [$mesPasado, 20, 'Servicios (luz, agua, internet)', 'Proveedor de internet', null, 'boleta', 180, 0, 'tarjeta'],
            [$hoy, 2, 'Alquiler', 'Inmobiliaria Los Olivos S.A.C.', '20999000111', 'factura', 2500, 0, 'transferencia'],
            [$hoy, 5, 'Insumos odontológicos', 'Dental Import Perú S.A.C.', '20999000222', 'factura', 850, 0, 'transferencia'],
            [$hoy, 9, 'Publicidad', 'Agencia digital', null, 'recibo_honorarios', 300, 0, 'billetera'],
        ] as [$mes, $d, $categoria, $proveedor, $ruc, $tipo, $subtotal, $igv, $forma]) {
            $registrar->ejecutar([
                'categoria_id' => $cat($categoria), 'proveedor_nombre' => $proveedor, 'proveedor_ruc' => $ruc,
                'tipo_comprobante' => $tipo, 'emitido_el' => $dia($mes, $d), 'subtotal' => $subtotal, 'igv' => $igv,
                'forma_pago' => $forma, 'pagado' => true, 'pagado_el' => $dia($mes, $d),
            ], $sedeId, $cajero);
        }
        // Uno pagado en efectivo desde la caja abierta y uno pendiente de pago.
        $registrar->ejecutar([
            'categoria_id' => $cat('Otros'), 'proveedor_nombre' => 'Bodega El Sol', 'descripcion' => 'Agua y útiles de limpieza',
            'tipo_comprobante' => 'boleta', 'emitido_el' => $hoy->toDateString(), 'subtotal' => 35.50, 'igv' => 0,
            'forma_pago' => 'efectivo', 'pagado' => true, 'desde_caja' => true,
        ], $sedeId, $cajero);
        $registrar->ejecutar([
            'categoria_id' => $cat('Mantenimiento de equipos'), 'proveedor_nombre' => 'Servicio Técnico Dental', 'proveedor_ruc' => '20999000444',
            'tipo_comprobante' => 'factura', 'emitido_el' => $hoy->toDateString(), 'subtotal' => 400, 'igv' => 0,
            'forma_pago' => 'transferencia', 'pagado' => false,
        ], $sedeId, $cajero);
    }

    /** Gabinete del Sillón 1 con parte del stock, y receta de insumos de la resina y la exodoncia. */
    private function gabineteDeEjemplo(int $sedeId, Usuario $titular): void
    {
        $mover = app(\App\Domain\Inventario\Acciones\MoverInventario::class);
        $gabinete = \App\Domain\Inventario\Modelos\Almacen::create(['sede_id' => $sedeId, 'nombre' => 'Gabinete 1', 'tipo' => 'gabinete', 'responsable_id' => Usuario::where('correo', 'like', 'asistente@%')->value('id'), 'activo' => true]);
        \App\Domain\Agenda\Modelos\Sillon::where('sede_id', $sedeId)->orderBy('nombre')->limit(1)->update(['almacen_id' => $gabinete->id]);
        foreach (['LD2401' => 20, 'RA2-778' => 2] as $numero => $cantidad) {
            $lote = \App\Domain\Inventario\Modelos\Lote::where('numero_lote', $numero)->first();
            if ($lote) {
                $mover->transferir($lote, $gabinete, $cantidad, $titular, 'Reposición del gabinete');
            }
        }
        $producto = fn ($nombre) => \App\Domain\Inventario\Modelos\Producto::where('nombre', $nombre)->value('id');
        $receta = [
            'RES-01' => [['Resina compuesta A2', 0.25, true], ['Lidocaína 2% con epinefrina', 1, false], ['Guantes de nitrilo talla M', 0.02, true]],
            'EXO-01' => [['Lidocaína 2% con epinefrina', 2, true], ['Agujas dentales cortas 30G', 0.01, true]],
        ];
        foreach ($receta as $codigo => $insumos) {
            $servicio = \App\Domain\Catalogos\Modelos\Servicio::where('codigo', $codigo)->value('id');
            foreach ($insumos as [$nombre, $cantidad, $obligatorio]) {
                if ($id = $producto($nombre)) {
                    \App\Domain\Inventario\Modelos\ServicioInsumo::create(['servicio_id' => $servicio, 'producto_id' => $id, 'cantidad' => $cantidad, 'obligatorio' => $obligatorio]);
                }
            }
        }

    }

    /**
     * Fichas de especialidad con historia: endodoncias, implantes con su control, casos de
     * ortodoncia con varios controles y sesiones de estética con consentimiento y lote.
     * Usa las mismas reglas que la app (cada atención se firma con el titular).
     */
    private function especialidadesDeEjemplo(Usuario $titular): void
    {
        $zona = config('agendadent.zona_horaria');
        $hoy = CarbonImmutable::now($zona)->startOfDay();
        $profesional = $titular->profesional();
        $pacientes = Paciente::with('historiaClinica')->orderBy('id')->skip(20)->take(9)->get()->values();
        if ($pacientes->count() < 9 || ! $profesional) {
            return;
        }
        $reloj = function (CarbonImmutable $momento) {
            CarbonImmutable::setTestNow($momento);
            \Illuminate\Support\Carbon::setTestNow($momento);
        };
        $atender = function (Paciente $paciente, string $motivo, CarbonImmutable $cuando, callable $detalle) use ($profesional, $titular, $reloj) {
            $reloj($cuando);
            $atencion = app(GuardarAtencion::class)->crear($paciente->historiaClinica, $profesional, [
                'tipo' => 'continuadora', 'motivo_consulta' => $motivo, 'anamnesis' => null, 'examen' => null, 'plan_terapeutico' => null,
            ]);
            $detalle($atencion);
            app(FirmarAtencion::class)->ejecutar($atencion->refresh(), $titular);

            return $atencion;
        };

        try {
            // Endodoncia
            foreach ([
                [$pacientes[0], 36, 'Dolor espontáneo nocturno en molar inferior.', 'pulpitis_irreversible_sintomatica', 'periodontitis_apical_sintomatica', [['MV', 21, 'Cúspide MV', 'K 25'], ['ML', 20.5, 'Cúspide ML', 'K 25'], ['D', 22, 'Cúspide DV', 'K 30']], 40],
                [$pacientes[1], 21, 'Cambio de color en incisivo tras un golpe.', 'necrosis_pulpar', 'absceso_apical_cronico', [['unico', 23.5, 'Borde incisal', 'K 40']], 15],
            ] as [$paciente, $pieza, $motivo, $pulpar, $periapical, $conductos, $dias]) {
                $atender($paciente, $motivo, $hoy->subDays($dias)->setTime(10, 30), function ($a) use ($pieza, $pulpar, $periapical, $conductos) {
                    $control = $pieza === 36 ? 46 : 11;
                    \App\Domain\Endodoncia\Modelos\PruebaVitalidad::create(['atencion_id' => $a->id, 'pieza_fdi' => $pieza, 'tipo' => 'frio', 'resultado' => $pulpar === 'necrosis_pulpar' ? 'negativa' : 'exagerada', 'pieza_control_fdi' => $control]);
                    \App\Domain\Endodoncia\Modelos\PruebaVitalidad::create(['atencion_id' => $a->id, 'pieza_fdi' => $pieza, 'tipo' => 'percusion_vertical', 'resultado' => 'dolorosa', 'pieza_control_fdi' => $control]);
                    $t = \App\Domain\Endodoncia\Modelos\TratamientoEndodoncia::create([
                        'atencion_id' => $a->id, 'pieza_fdi' => $pieza, 'diagnostico_pulpar' => $pulpar, 'diagnostico_periapical' => $periapical,
                        'tecnica_instrumentacion' => 'Rotatoria', 'tecnica_obturacion' => 'Condensación lateral', 'cemento' => 'AH Plus', 'sesiones' => count($conductos) > 1 ? 2 : 1,
                    ]);
                    foreach ($conductos as [$nombre, $longitud, $referencia, $lima]) {
                        $t->conductos()->create(['nombre' => $nombre === 'ML' ? 'M' : $nombre, 'longitud_trabajo_mm' => $longitud, 'referencia_cuspidea' => $referencia, 'lima_maestra' => $lima, 'obturado' => true]);
                    }
                });
            }

            // Implantes: uno ya cargado y con control, otro osteointegrando
            $implantes = [];
            foreach ([[$pacientes[2], 36, 'LT-2026-0418', 120], [$pacientes[3], 46, 'LT-2026-0731', 30]] as [$paciente, $pieza, $lote, $dias]) {
                $atender($paciente, 'Colocación de implante por pieza ausente.', $hoy->subDays($dias)->setTime(9, 0), function ($a) use ($pieza, $lote, &$implantes) {
                    $implantes[] = \App\Domain\Implantes\Modelos\ImplanteColocado::create([
                        'paciente_id' => $a->historiaClinica->paciente_id, 'atencion_id' => $a->id, 'profesional_id' => $a->profesional_id,
                        'colocado_el' => $a->creado_en->timezone(config('agendadent.zona_horaria'))->toDateString(),
                        'pieza_fdi' => $pieza, 'marca' => 'Straumann', 'sistema' => 'BLT', 'diametro_mm' => 4.1, 'longitud_mm' => 10, 'lote' => $lote,
                        'torque_insercion_ncm' => 35, 'tipo_carga' => 'diferida', 'injerto_oseo' => $pieza === 36, 'membrana' => $pieza === 36,
                    ]);
                });
            }
            $atender($pacientes[2], 'Control de implante y carga protésica.', $hoy->subDays(10)->setTime(11, 0), function ($a) use ($implantes) {
                \App\Domain\Implantes\Modelos\ImplanteControl::create(['implante_id' => $implantes[0]->id, 'atencion_id' => $a->id, 'fecha' => $a->creado_en->timezone(config('agendadent.zona_horaria'))->toDateString(), 'estabilidad' => 'firme', 'sangrado_perimplantario' => false, 'profundidad_sondaje_mm' => 3, 'observaciones' => 'Buena osteointegración. Se coloca corona.']);
            });
            $implantes[0]->update(['estado' => 'cargado', 'cargado_el' => $hoy->subDays(10)->toDateString()]);

            // Ortodoncia: dos casos con controles mensuales
            foreach ([
                [$pacientes[4], 'brackets_metalicos', 'clase_ii_div_1', 'Corregir apiñamiento y resalte aumentado.', 24, 5, ['0.014 NiTi', '0.016 NiTi', '0.016x0.022 NiTi', '0.017x0.025 NiTi', '0.019x0.025 acero']],
                [$pacientes[5], 'alineadores', 'clase_i', 'Alinear incisivos y cerrar diastema.', 12, 3, ['Alineador 1-4', 'Alineador 5-8', 'Alineador 9-12']],
            ] as [$paciente, $tipo, $clase, $objetivo, $meses, $controles, $arcos]) {
                $inicio = $hoy->subMonthsNoOverflow($controles);
                $reloj($inicio->setTime(16, 0));
                $caso = \App\Domain\Ortodoncia\Modelos\CasoOrtodoncia::create([
                    'paciente_id' => $paciente->id, 'profesional_id' => $titular->id, 'tipo_aparatologia' => $tipo, 'diagnostico_clase' => $clase, 'objetivo' => $objetivo,
                    'inicio_el' => $inicio->toDateString(), 'duracion_estimada_meses' => $meses, 'fin_estimado_el' => $inicio->addMonthsNoOverflow($meses)->toDateString(),
                ]);
                foreach (['alineacion', 'nivelacion', 'cierre_espacios', 'detallado', 'retencion'] as $i => $fase) {
                    $caso->fases()->create(['orden' => $i + 1, 'nombre' => $fase]);
                }
                for ($n = 0; $n < $controles; $n++) {
                    $fecha = $inicio->addMonthsNoOverflow($n)->setTime(16, 0);
                    $ultimo = $n === $controles - 1;
                    $atender($paciente, $n === 0 ? 'Instalación de aparatología.' : 'Control de ortodoncia.', $fecha, function ($a) use ($caso, $n, $tipo, $arcos, $ultimo, $hoy) {
                        if ($n === 0) {
                            $piezas = $tipo === 'alineadores' ? [null] : [13, 12, 11, 21, 22, 23, 33, 32, 31, 41, 42, 43];
                            foreach ($piezas as $p) {
                                \App\Domain\Ortodoncia\Modelos\Aparatologia::create(['caso_id' => $caso->id, 'pieza_fdi' => $p, 'dispositivo' => $tipo === 'alineadores' ? 'alineador' : 'bracket', 'marca' => $tipo === 'alineadores' ? 'Invisalign' : 'American Orthodontics', 'instalado_en' => now(), 'atencion_instalacion_id' => $a->id]);
                            }
                        }
                        \App\Domain\Ortodoncia\Modelos\ControlOrtodoncia::create([
                            'caso_id' => $caso->id, 'atencion_id' => $a->id, 'numero_control' => $n + 1,
                            'fase_id' => $caso->fases()->where('orden', min(2, intdiv($n, 2) + 1))->value('id'),
                            'arco_superior' => $arcos[$n], 'arco_inferior' => $arcos[$n], 'elasticos' => $n >= 3 ? 'Clase II 3/16 ligeros' : null,
                            'procedimientos' => $n === 0 ? 'Cementado de brackets y primer arco.' : 'Cambio de arco y ligaduras.',
                            'adherencia_paciente' => ['buena', 'buena', 'regular', 'buena', 'buena'][$n],
                            'proximo_control_el' => $ultimo ? $hoy->addDays(21)->toDateString() : null,
                        ]);
                    });
                }
                $caso->update(['estado' => 'activo']);
                // Alineación terminada; la segunda fase en curso.
                $caso->fases()->where('orden', 1)->update(['estado' => 'completada', 'inicio_real_el' => $inicio->toDateString(), 'fin_real_el' => $inicio->addMonthsNoOverflow(2)->toDateString()]);
                $caso->fases()->where('orden', 2)->update(['estado' => 'en_curso', 'inicio_real_el' => $inicio->addMonthsNoOverflow(2)->toDateString()]);
            }

            // Estética: consentimiento firmado en la misma atención y lote descontado
            $reloj($hoy->subDays(60)->setTime(9, 0));
            $servicio = Servicio::firstOrCreate(['codigo' => 'EST-01'], ['nombre' => 'Relleno con ácido hialurónico', 'precio_lista' => 900, 'tipo_afectacion_igv' => '10', 'requiere_pieza' => false]);
            $producto = \App\Domain\Inventario\Modelos\Producto::create(['nombre' => 'Ácido hialurónico 1 ml', 'unidad_medida' => 'unidad', 'stock_minimo' => 2]);
            $plantilla = PlantillaConsentimiento::where('tipo', 'informado')->first();
            $lote = null;
            foreach ([[$pacientes[6], 'labios', 45], [$pacientes[7], 'surco_nasogeniano', 20]] as [$paciente, $zonaFacial, $dias]) {
                $atender($paciente, 'Armonización facial.', $hoy->subDays($dias)->setTime(15, 0), function ($a) use ($servicio, $producto, $plantilla, $titular, $zonaFacial, &$lote, $hoy) {
                    $lote ??= app(\App\Domain\Inventario\Acciones\MoverInventario::class)->ingresar($producto, $a->sede_id, 'AH-2026-11', $hoy->addMonths(14)->toDateString(), 8, $titular, 'Compra', 380);
                    $archivo = \Illuminate\Http\UploadedFile::fake()->createWithContent('consentimiento-firmado.pdf', "%PDF-1.4\n% Consentimiento firmado en papel (demostración)\n");
                    $consentimiento = app(\App\Domain\Consentimientos\Acciones\RegistrarConsentimiento::class)->ejecutar($a, $plantilla, 'manuscrito_digitalizado', $archivo, $titular);
                    $sesion = \App\Domain\Estetica\Modelos\SesionEstetica::create([
                        'atencion_id' => $a->id, 'paciente_id' => $a->historiaClinica->paciente_id, 'profesional_id' => $a->profesional_id,
                        'servicio_id' => $servicio->id, 'consentimiento_id' => $consentimiento->id, 'zona' => $zonaFacial, 'tecnica' => 'Cánula 25G', 'observaciones' => 'Sin complicaciones inmediatas.',
                    ]);
                    $mov = app(\App\Domain\Inventario\Acciones\MoverInventario::class)->mover($lote, 'salida', 1, $titular, 'Sesión estética', $a->id);
                    $sesion->insumos()->create(['producto_id' => $producto->id, 'lote_id' => $lote->id, 'cantidad' => 1, 'unidad' => 'ml', 'movimiento_inventario_id' => $mov->id]);
                });
            }
        } finally {
            CarbonImmutable::setTestNow();
            \Illuminate\Support\Carbon::setTestNow();
        }
    }

    /** Productos con lotes: uno bajo el mínimo, uno por vencer y uno con un lote vencido. */
    private function inventarioDeEjemplo(Usuario $usuario, int $sedeId): void
    {
        $mover = app(\App\Domain\Inventario\Acciones\MoverInventario::class);
        $hoy = now(config('agendadent.zona_horaria'));
        $f = fn ($dias) => $hoy->copy()->addDays($dias)->toDateString();
        foreach ([
            ['Lidocaína 2% con epinefrina', 'carpule', 50, true, [['LD2401', $f(300), 120], ['LD2312', $f(25), 30]]],
            ['Resina compuesta A2', 'jeringa', 6, false, [['RA2-778', $f(420), 4]]],
            ['Guantes de nitrilo talla M', 'caja', 5, false, [[null, null, 14]]],
            ['Hipoclorito de sodio 5.25%', 'frasco', 3, true, [['HS-115', $f(-10), 2], ['HS-120', $f(200), 6]]],
            ['Agujas dentales cortas 30G', 'caja', 4, false, [['AG30-55', $f(700), 9]]],
            ['Ionómero de vidrio', 'frasco', 2, true, [['IV-0921', $f(45), 3]]],
        ] as [$nombre, $unidad, $minimo, $controlado, $lotes]) {
            $p = \App\Domain\Inventario\Modelos\Producto::create(['nombre' => $nombre, 'unidad_medida' => $unidad, 'stock_minimo' => $minimo, 'controlado' => $controlado]);
            foreach ($lotes as [$lote, $vence, $cantidad]) {
                $mover->ingresar($p, $sedeId, $lote, $vence, $cantidad, $usuario, 'Compra inicial');
            }
        }
        $lido = \App\Domain\Inventario\Modelos\Lote::where('numero_lote', 'LD2401')->first();
        $mover->mover($lido, 'salida', 12, $usuario, 'Uso en gabinete');
    }
}
