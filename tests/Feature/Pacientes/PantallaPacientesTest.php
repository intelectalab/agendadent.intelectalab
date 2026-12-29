<?php

namespace Tests\Feature\Pacientes;

use App\Domain\Empresa\Modelos\Empresa;
use App\Domain\HistoriaClinica\Modelos\HistoriaClinica;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Integrations\Reniec\ConsultaReniec;
use App\Integrations\Reniec\ReniecSimulado;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('tenancy')]
class PantallaPacientesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ClinicasDemoSeeder::class);
        app(ContextoEmpresa::class)->limpiar();
    }

    private function clinica(string $ruc): Empresa
    {
        return Empresa::where('ruc', $ruc)->firstOrFail();
    }

    private function datosValidos(array $cambios = []): array
    {
        return array_merge([
            'tipo_documento' => 'DNI', 'numero_documento' => '70000099',
            'nombres' => 'Ana Sofía', 'apellido_paterno' => 'Gutiérrez', 'apellido_materno' => 'Lima',
            'fecha_nacimiento' => '1995-02-10', 'sexo' => 'F', 'telefono' => '999 111 222',
        ], $cambios);
    }

    public function test_el_listado_muestra_solo_los_pacientes_de_la_clinica_activa(): void
    {
        $this->comoUsuario('dra.ana@sonrisa.demo')
            ->get('/pacientes')
            ->assertOk()
            ->assertSee('Quispe')
            ->assertDontSee('Mendoza');

        $this->comoUsuario('dr.carlos@norte.demo')
            ->get('/pacientes')
            ->assertOk()
            ->assertSee('Mendoza')
            ->assertDontSee('Quispe');
    }

    public function test_la_busqueda_no_encuentra_pacientes_de_otra_clinica(): void
    {
        $this->comoUsuario('dra.ana@sonrisa.demo')
            ->get('/pacientes?buscar=Mendoza')
            ->assertOk()
            ->assertSee('No hay pacientes que coincidan');
    }

    public function test_registrar_un_paciente_abre_su_historia_clinica_en_la_clinica_activa(): void
    {
        $norte = $this->clinica('20999999902');

        $this->comoUsuario('dr.carlos@norte.demo')
            ->post('/pacientes', $this->datosValidos(['empresa_id' => $this->clinica('20999999901')->id]))
            ->assertRedirect()
            ->assertSessionHas('exito');

        app(ContextoEmpresa::class)->fijar($norte->id);
        $paciente = Paciente::where('numero_documento', '70000099')->firstOrFail();
        $this->assertSame($norte->id, $paciente->empresa_id);
        $this->assertNotNull($paciente->validado_reniec_en);
        $this->assertSame('HC-000003', $paciente->historiaClinica->numero);
    }

    public function test_si_reniec_no_responde_el_paciente_se_registra_igual(): void
    {
        $reniec = new ReniecSimulado;
        $reniec->caido = true;
        $this->app->instance(ConsultaReniec::class, $reniec);
        $sonrisa = $this->clinica('20999999901');

        $this->comoUsuario('dra.ana@sonrisa.demo')
            ->post('/pacientes', $this->datosValidos())
            ->assertSessionHasNoErrors();

        app(ContextoEmpresa::class)->fijar($sonrisa->id);
        $this->assertNull(Paciente::where('numero_documento', '70000099')->firstOrFail()->validado_reniec_en);
    }

    public function test_el_mismo_dni_no_se_repite_en_una_clinica_pero_si_puede_estar_en_otra(): void
    {
        $this->comoUsuario('dra.ana@sonrisa.demo')
            ->post('/pacientes', $this->datosValidos(['numero_documento' => '70000001']))
            ->assertSessionHasErrors('numero_documento');

        $this->comoUsuario('dr.carlos@norte.demo')
            ->post('/pacientes', $this->datosValidos(['numero_documento' => '70000001']))
            ->assertSessionHasNoErrors();
    }

    public function test_valida_los_campos_obligatorios(): void
    {
        $this->comoUsuario('dra.ana@sonrisa.demo')
            ->post('/pacientes', ['tipo_documento' => 'DNI', 'numero_documento' => '123'])
            ->assertSessionHasErrors(['numero_documento', 'nombres', 'apellido_paterno', 'fecha_nacimiento', 'sexo']);

        app(ContextoEmpresa::class)->fijar($this->clinica('20999999901')->id);
        $this->assertSame(3, HistoriaClinica::count());
    }
}
