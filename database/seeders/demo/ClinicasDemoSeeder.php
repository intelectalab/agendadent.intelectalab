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
                    ['recepcion@sonrisa.demo', 'Rocío Salas', 'recepcion', null],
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
                        $u->tipo_licencia = $rol === 'odontologo_titular' ? 'completa' : 'administrativa';
                        $u->save();
                    });
                    $usuario->roles()->syncWithoutDetaching([Rol::whereNull('empresa_id')->where('codigo', $rol)->value('id')]);

                    if ($prof) {
                        [$tipo, $doc, $nombres, $apellidos, $cop, $esp] = $prof;
                        Profesional::firstOrCreate(['numero_documento' => $doc], [
                            'usuario_id' => $usuario->id, 'tipo_documento' => $tipo, 'nombres' => $nombres,
                            'apellidos' => $apellidos, 'numero_colegiatura' => $cop, 'especialidad' => $esp,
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

        // Una caja ya cerrada con el pago de la primera cuota.
        $cajero = Usuario::whereHas('roles', fn ($q) => $q->where('codigo', 'recepcion'))->first() ?? $odontologo;
        $operar = app(OperarCaja::class);
        $sesion = $operar->abrir(Sede::orderBy('id')->value('id'), 100, $cajero);
        app(RegistrarPago::class)->ejecutar($pacientes[0], (float) $plan->cuotas()->first()->monto, 'efectivo', null, $cajero);
        $operar->cerrar($sesion, $sesion->montosSistema(), null, $cajero);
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
}
