<?php

namespace Tests\Feature\Tenancy;

use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ConsultaSinEmpresaException;
use App\Support\Tenancy\ContextoEmpresa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** CLAUDE.md 2.1 y docs/plan-pruebas.md §2. */
#[Group('tenancy')]
class AislamientoMultiempresaTest extends TestCase
{
    use RefreshDatabase;

    private function sembrarDosEmpresas(): array
    {
        $a = $this->crearEmpresa('20000000001', 'Clínica A');
        $b = $this->crearEmpresa('20000000002', 'Clínica B');

        $this->comoEmpresa($b);
        $pacienteB = Paciente::create([
            'tipo_documento' => 'DNI', 'numero_documento' => '40000002',
            'nombres' => 'Rosa', 'apellido_paterno' => 'DeB',
            'fecha_nacimiento' => '1985-01-01', 'sexo' => 'F',
        ]);

        $this->comoEmpresa($a);
        Paciente::create([
            'tipo_documento' => 'DNI', 'numero_documento' => '40000001',
            'nombres' => 'Luis', 'apellido_paterno' => 'DeA',
            'fecha_nacimiento' => '1990-01-01', 'sexo' => 'M',
        ]);

        return [$a, $b, $pacienteB];
    }

    public function test_un_listado_solo_devuelve_registros_de_la_empresa_activa(): void
    {
        [$a] = $this->sembrarDosEmpresas();

        $this->assertSame(['DeA'], Paciente::pluck('apellido_paterno')->all());
    }

    public function test_un_registro_de_otra_empresa_no_se_encuentra_por_su_identificador(): void
    {
        [, , $pacienteB] = $this->sembrarDosEmpresas();

        $this->assertNull(Paciente::find($pacienteB->id));
        $this->assertNull(Paciente::where('uuid', $pacienteB->uuid)->first());
    }

    public function test_una_busqueda_que_coincide_con_datos_de_otra_empresa_no_los_devuelve(): void
    {
        $this->sembrarDosEmpresas();

        $this->assertCount(0, Paciente::where('apellido_paterno', 'like', '%DeB%')->get());
    }

    public function test_un_empresa_id_enviado_desde_afuera_se_ignora(): void
    {
        [$a, $b] = $this->sembrarDosEmpresas();

        $paciente = Paciente::create([
            'empresa_id' => $b->id, // intento de inyección
            'tipo_documento' => 'SIN_DOCUMENTO',
            'nombres' => 'Intruso', 'apellido_paterno' => 'X',
            'fecha_nacimiento' => '2000-01-01', 'sexo' => 'M',
        ]);

        $this->assertSame($a->id, $paciente->fresh()->empresa_id);
    }

    public function test_una_consulta_sin_empresa_activa_falla_en_lugar_de_devolver_filas(): void
    {
        $this->sembrarDosEmpresas();
        app(ContextoEmpresa::class)->limpiar();

        $this->expectException(ConsultaSinEmpresaException::class);
        Paciente::all();
    }

    public function test_crear_sin_empresa_activa_falla(): void
    {
        $this->expectException(ConsultaSinEmpresaException::class);
        Paciente::create([
            'tipo_documento' => 'SIN_DOCUMENTO', 'nombres' => 'X', 'apellido_paterno' => 'Y',
            'fecha_nacimiento' => '2000-01-01', 'sexo' => 'M',
        ]);
    }

    public function test_empresa_id_no_se_puede_cambiar(): void
    {
        [$a, $b] = $this->sembrarDosEmpresas();
        $paciente = Paciente::first();

        $this->expectException(\LogicException::class);
        $paciente->forceFill(['empresa_id' => $b->id])->save();
    }
}
