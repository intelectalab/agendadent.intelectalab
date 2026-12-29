<?php

namespace Database\Seeders\Demo;

use App\Domain\Acceso\Modelos\Rol;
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
use Illuminate\Support\Facades\Hash;

/**
 * Datos FICTICIOS para demostración en local. Nunca corre en producción.
 * Los números de colegiatura son de prueba (COP-DEMO-…), no reales.
 */
class ClinicasDemoSeeder extends Seeder
{
    public function run(RegistrarPaciente $registrar, GuardarAtencion $guardar, FirmarAtencion $firmar, ContextoEmpresa $contexto): void
    {
        $this->call(RolesYPermisosSeeder::class);
        $clave = Hash::make(config('agendadent.clave_demo'));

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
                Sede::firstOrCreate(['nombre' => 'Sede principal'], ['direccion' => 'Lima']);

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
                        $firmar->ejecutar($atencion, $primerOdontologo);
                    }
                }
            });
        }
    }
}
