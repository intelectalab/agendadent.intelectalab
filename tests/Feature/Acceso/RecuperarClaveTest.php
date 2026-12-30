<?php

namespace Tests\Feature\Acceso;

use App\Domain\Acceso\Modelos\Usuario;
use App\Mail\RecuperarClave;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RecuperarClaveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(ClinicasDemoSeeder::class);
        app(ContextoEmpresa::class)->limpiar();
    }

    private function pedirEnlace(string $correo = 'recepcion@sonrisa.demo'): ?string
    {
        $this->post('/olvide-mi-clave', ['correo' => $correo])->assertRedirect('/login');
        $enlace = null;
        Mail::assertSent(RecuperarClave::class, function ($m) use (&$enlace) {
            $enlace = $m->enlace;

            return true;
        });

        return $enlace;
    }

    public function test_envia_un_enlace_y_permite_cambiar_la_clave_una_sola_vez(): void
    {
        $enlace = $this->pedirEnlace();
        $ruta = parse_url($enlace, PHP_URL_PATH);
        $this->get($ruta)->assertOk()->assertSee('Elige tu contraseña nueva');

        $this->post($ruta, ['clave' => 'NuevaClave2027', 'clave_confirmation' => 'NuevaClave2027'])->assertRedirect('/login');
        $this->assertTrue(Hash::check('NuevaClave2027', Usuario::where('correo', 'recepcion@sonrisa.demo')->value('clave_hash')));

        $this->get($ruta)->assertStatus(410);
        $this->post('/login', ['correo' => 'recepcion@sonrisa.demo', 'clave' => 'NuevaClave2027'])->assertRedirect(route('inicio'));
    }

    public function test_no_revela_si_el_correo_existe(): void
    {
        $this->post('/olvide-mi-clave', ['correo' => 'nadie@ejemplo.com'])->assertRedirect('/login')->assertSessionHas('exito');
        Mail::assertNothingSent();
    }

    public function test_el_enlace_vence_y_solo_se_guarda_su_huella(): void
    {
        $enlace = $this->pedirEnlace();
        $token = basename(parse_url($enlace, PHP_URL_PATH));
        $this->assertFalse(DB::table('recuperacion_clave')->where('token_hash', $token)->exists());

        $this->travel(61)->minutes();
        $this->get(parse_url($enlace, PHP_URL_PATH))->assertStatus(410);
    }

    public function test_exige_una_clave_segura(): void
    {
        $ruta = parse_url($this->pedirEnlace(), PHP_URL_PATH);
        $this->post($ruta, ['clave' => 'corta', 'clave_confirmation' => 'corta'])->assertSessionHasErrors('clave');
    }
}
