<?php

namespace Tests\Feature\Acceso;

use App\Domain\Acceso\Modelos\Rol;
use App\Domain\Acceso\Modelos\Usuario;
use App\Support\Seguridad\Totp;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UsuariosYSeguridadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ClinicasDemoSeeder::class);
        app(ContextoEmpresa::class)->limpiar();
    }

    private function rol(string $codigo): int
    {
        return Rol::whereNull('empresa_id')->where('codigo', $codigo)->value('id');
    }

    public function test_totp_cumple_los_vectores_del_rfc_6238(): void
    {
        $secreto = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // "12345678901234567890"
        $this->assertSame('287082', Totp::codigo($secreto, 59));
        $this->assertSame('081804', Totp::codigo($secreto, 1111111109));
        $this->assertTrue(Totp::verificar($secreto, '287 082', 59));
        $this->assertFalse(Totp::verificar($secreto, '287083', 59));
    }

    public function test_el_admin_crea_una_recepcionista_con_clave_temporal(): void
    {
        $r = $this->comoUsuario('admin@sonrisa.demo')->post('/usuarios', [
            'nombre' => 'Carla Ruiz', 'correo' => 'carla@sonrisa.demo', 'roles' => [$this->rol('recepcion')],
        ]);
        $r->assertRedirect()->assertSessionHas('clave_temporal');
        $usuario = Usuario::where('correo', 'carla@sonrisa.demo')->first();
        $this->assertTrue($usuario->debe_cambiar_clave);
        $this->assertSame(DB::table('empresa')->where('ruc', '20999999901')->value('id'), $usuario->empresa_id);
        $this->assertSame('administrativa', $usuario->tipo_licencia);
    }

    public function test_un_odontologo_nuevo_exige_colegiatura_y_crea_su_ficha_profesional(): void
    {
        $this->comoUsuario('admin@sonrisa.demo')->post('/usuarios', [
            'nombre' => 'Dr. Luis Paz', 'correo' => 'luis@sonrisa.demo', 'roles' => [$this->rol('odontologo_asociado')],
        ])->assertSessionHasErrors(['profesional.numero_colegiatura', 'profesional.numero_documento']);

        $this->post('/usuarios', [
            'nombre' => 'Dr. Luis Paz', 'correo' => 'luis@sonrisa.demo', 'roles' => [$this->rol('odontologo_asociado')],
            'profesional' => ['tipo_documento' => 'DNI', 'numero_documento' => '40000999', 'nombres' => 'Luis', 'apellidos' => 'Paz Soto', 'numero_colegiatura' => 'COP-DEMO-099'],
        ])->assertSessionHasNoErrors();

        $usuario = Usuario::where('correo', 'luis@sonrisa.demo')->first();
        $this->assertSame('COP-DEMO-099', app(ContextoEmpresa::class)->ejecutarComo($usuario->empresa_id, fn () => $usuario->profesional()->numero_colegiatura));
    }

    public function test_no_se_combina_caja_con_acceso_clinico_salvo_el_titular(): void
    {
        $this->comoUsuario('admin@sonrisa.demo')->post('/usuarios', [
            'nombre' => 'Mixto', 'correo' => 'mixto@sonrisa.demo', 'roles' => [$this->rol('asistente'), $this->rol('recepcion')],
        ])->assertSessionHasErrors('roles');
        $this->assertNull(Usuario::where('correo', 'mixto@sonrisa.demo')->first());
    }

    public function test_el_admin_no_ve_ni_edita_usuarios_de_otra_clinica(): void
    {
        $ajeno = Usuario::where('correo', 'dr.carlos@norte.demo')->first();
        $this->comoUsuario('admin@sonrisa.demo')->get('/usuarios')->assertDontSee('dr.carlos@norte.demo');
        $this->get("/usuarios/{$ajeno->uuid}/editar")->assertNotFound();
        $this->post("/usuarios/{$ajeno->uuid}/restablecer-clave")->assertNotFound();
    }

    public function test_solo_el_admin_gestiona_usuarios(): void
    {
        $this->comoUsuario('dra.ana@sonrisa.demo')->get('/usuarios')->assertForbidden();
    }

    public function test_el_admin_no_puede_desactivarse_a_si_mismo(): void
    {
        $admin = Usuario::where('correo', 'admin@sonrisa.demo')->first();
        $this->comoUsuario('admin@sonrisa.demo')->put("/usuarios/{$admin->uuid}", ['nombre' => 'X', 'roles' => [$this->rol('admin')]])
            ->assertSessionHasErrors('roles');
    }

    public function test_un_usuario_desactivado_no_puede_ingresar(): void
    {
        $recepcion = Usuario::where('correo', 'recepcion@sonrisa.demo')->first();
        $this->comoUsuario('admin@sonrisa.demo')->put("/usuarios/{$recepcion->uuid}", ['nombre' => $recepcion->nombre, 'roles' => [$this->rol('recepcion')]]);
        auth()->logout();
        $this->post('/login', ['correo' => 'recepcion@sonrisa.demo', 'clave' => 'demo1234'])->assertSessionHasErrors('correo');
    }

    public function test_la_clave_temporal_obliga_a_cambiarla_antes_de_usar_el_sistema(): void
    {
        $recepcion = Usuario::where('correo', 'recepcion@sonrisa.demo')->first();
        $clave = $this->comoUsuario('admin@sonrisa.demo')->post("/usuarios/{$recepcion->uuid}/restablecer-clave")->getSession()->get('clave_temporal');
        auth()->logout();

        $this->post('/login', ['correo' => 'recepcion@sonrisa.demo', 'clave' => $clave])->assertRedirect('/');
        $this->get('/agenda')->assertRedirect('/mi-cuenta');
        $this->put('/mi-cuenta/clave', ['clave_actual' => $clave, 'clave' => 'NuevaClave2027', 'clave_confirmation' => 'NuevaClave2027'])->assertRedirect();
        $this->get('/agenda')->assertOk();
    }

    public function test_segundo_factor_obligatorio_para_roles_clinicos_y_verificacion_al_ingresar(): void
    {
        config(['agendadent.segundo_factor_obligatorio' => true]);
        $this->post('/login', ['correo' => 'dra.ana@sonrisa.demo', 'clave' => 'demo1234']);
        $this->get('/agenda')->assertRedirect('/mi-cuenta/segundo-factor');

        $this->get('/mi-cuenta/segundo-factor')->assertOk()->assertSee('<svg', false);
        $secreto = session('segundo_factor_nuevo');
        $this->post('/mi-cuenta/segundo-factor', ['codigo' => '000000'])->assertSessionHasErrors('codigo');
        $this->post('/mi-cuenta/segundo-factor', ['codigo' => Totp::codigo($secreto)])->assertRedirect();
        $this->get('/agenda')->assertOk();

        // En el siguiente ingreso se pide el código.
        $this->post('/salir');
        $this->post('/login', ['correo' => 'dra.ana@sonrisa.demo', 'clave' => 'demo1234']);
        $this->get('/pacientes')->assertRedirect('/segundo-factor');
        $this->post('/segundo-factor', ['codigo' => '111111'])->assertSessionHasErrors('codigo');
        $this->post('/segundo-factor', ['codigo' => Totp::codigo($secreto)])->assertRedirect();
        $this->get('/pacientes')->assertOk();
        $this->assertNotSame($secreto, Usuario::where('correo', 'dra.ana@sonrisa.demo')->value('segundo_factor_secreto'), 'El secreto se guarda cifrado');
    }

    public function test_recepcion_no_necesita_segundo_factor(): void
    {
        config(['agendadent.segundo_factor_obligatorio' => true]);
        $this->comoUsuario('recepcion@sonrisa.demo')->get('/agenda')->assertOk();
    }

    public function test_inicio_muestra_resumen_segun_el_rol(): void
    {
        $this->comoUsuario('recepcion@sonrisa.demo')->get('/')->assertOk()->assertSee('Cobrado hoy')->assertSee('Sala de espera');
        $this->comoUsuario('dra.ana@sonrisa.demo')->get('/')->assertOk()->assertSee('Mis pacientes hoy');
    }

    public function test_reportes_y_exportacion_para_el_contador_pero_no_para_recepcion(): void
    {
        $this->comoUsuario('recepcion@sonrisa.demo')->get('/reportes')->assertForbidden();
        $this->comoUsuario('admin@sonrisa.demo')->get('/reportes')->assertOk()->assertSee('Cobranza por medio de pago')->assertSee('Efectivo');
        $csv = $this->get('/reportes/pagos.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('CP-000001', $csv);
        $this->assertStringNotContainsString('Mendoza', $csv, 'Sin pagos de otra clínica');
    }
}
