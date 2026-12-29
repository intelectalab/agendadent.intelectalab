<?php

namespace Tests\Feature\Acceso;

use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('tenancy')]
class AccesoYRolesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ClinicasDemoSeeder::class);
        app(ContextoEmpresa::class)->limpiar();
    }

    private function pacienteDe(string $ruc, string $documento): Paciente
    {
        $empresaId = DB::table('empresa')->where('ruc', $ruc)->value('id');

        return app(ContextoEmpresa::class)->ejecutarComo($empresaId, fn () => Paciente::where('numero_documento', $documento)->firstOrFail());
    }

    private function atencionDeSonrisa(): object
    {
        $empresaId = DB::table('empresa')->where('ruc', '20999999901')->value('id');

        return DB::table('atencion')->where('empresa_id', $empresaId)->first();
    }

    public function test_sin_sesion_se_redirige_al_inicio_de_sesion(): void
    {
        $this->get('/pacientes')->assertRedirect('/login');
    }

    public function test_inicia_sesion_con_credenciales_correctas(): void
    {
        $this->post('/login', ['correo' => 'dra.ana@sonrisa.demo', 'clave' => 'demo1234'])->assertRedirect('/pacientes');
        $this->assertAuthenticated();
    }

    public function test_rechaza_una_contrasena_incorrecta(): void
    {
        $this->post('/login', ['correo' => 'dra.ana@sonrisa.demo', 'clave' => 'otra'])->assertSessionHasErrors('correo');
        $this->assertGuest();
    }

    public function test_un_paciente_de_otra_clinica_responde_404_aunque_se_conozca_su_identificador(): void
    {
        $deNorte = $this->pacienteDe('20999999902', '70000011');

        $this->comoUsuario('dra.ana@sonrisa.demo')->get("/pacientes/{$deNorte->uuid}")->assertNotFound();
    }

    public function test_recepcion_ve_datos_administrativos_pero_no_la_historia_clinica(): void
    {
        $paciente = $this->pacienteDe('20999999901', '70000001');
        $antes = DB::table('auditoria_acceso')->count();

        $this->comoUsuario('recepcion@sonrisa.demo')->get("/pacientes/{$paciente->uuid}")
            ->assertOk()
            ->assertSee('Tu rol no tiene acceso a la historia clínica')
            ->assertDontSee('Dolor al masticar');

        $this->assertSame($antes, DB::table('auditoria_acceso')->count());
    }

    public function test_recepcion_no_puede_abrir_una_atencion_ni_con_el_enlace_directo(): void
    {
        $atencion = $this->atencionDeSonrisa();

        $this->comoUsuario('recepcion@sonrisa.demo')->get("/atenciones/{$atencion->uuid}")->assertForbidden();
    }

    public function test_el_admin_no_accede_a_contenido_clinico_pero_si_a_la_auditoria(): void
    {
        $atencion = $this->atencionDeSonrisa();

        $this->comoUsuario('admin@sonrisa.demo')->get("/atenciones/{$atencion->uuid}")->assertForbidden();
        $this->comoUsuario('admin@sonrisa.demo')->get('/auditoria')->assertOk();
        $this->comoUsuario('dra.ana@sonrisa.demo')->get('/auditoria')->assertForbidden();
    }

    public function test_abrir_la_historia_clinica_queda_registrado_en_la_auditoria(): void
    {
        $paciente = $this->pacienteDe('20999999901', '70000001');

        $this->comoUsuario('dra.ana@sonrisa.demo')->get("/pacientes/{$paciente->uuid}")->assertOk()->assertSee('Dolor al masticar');

        $this->assertDatabaseHas('auditoria_acceso', ['paciente_id' => $paciente->id, 'accion' => 'ver_historia_clinica']);
        $this->comoUsuario('admin@sonrisa.demo')->get('/auditoria')->assertSee('Abrió la historia clínica')->assertSee('Dra. Ana Torres');
    }

    public function test_la_auditoria_de_una_clinica_no_muestra_accesos_de_otra(): void
    {
        $deNorte = $this->pacienteDe('20999999902', '70000011');
        $this->comoUsuario('dr.carlos@norte.demo')->get("/pacientes/{$deNorte->uuid}")->assertOk();

        $this->comoUsuario('admin@sonrisa.demo')->get('/auditoria')->assertDontSee('Medina')->assertDontSee('Mendoza');
    }
}
