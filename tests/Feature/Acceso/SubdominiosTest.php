<?php

namespace Tests\Feature\Acceso;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Empresa\Modelos\Empresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubdominiosTest extends TestCase
{
    use RefreshDatabase;

    private const DOMINIOS = [
        'DOMINIO_COMERCIAL' => 'agendadent.test',
        'DOMINIO_APP' => 'app.agendadent.test',
        'DOMINIO_PACIENTES' => 'pacientes.agendadent.test',
    ];

    private function separar(): void
    {
        foreach (self::DOMINIOS as $clave => $valor) {
            putenv("$clave=$valor");
            $_ENV[$clave] = $_SERVER[$clave] = $valor;
        }
        $this->refreshApplication();
        $this->refreshDatabase();   // la app nueva abre otra conexión: su propia transacción que se deshace
        $this->seed(ClinicasDemoSeeder::class);
    }

    protected function tearDown(): void
    {
        foreach (array_keys(self::DOMINIOS) as $clave) {
            putenv($clave);
            unset($_ENV[$clave], $_SERVER[$clave]);
        }
        parent::tearDown();
    }

    public function test_sin_subdominios_todo_responde_en_un_solo_dominio(): void
    {
        $this->get('/conoce')->assertOk()->assertSee('en orden', false)->assertSee(route('login'), false);
        $this->get('/login')->assertOk();
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_con_subdominios_cada_cara_responde_solo_en_el_suyo(): void
    {
        $this->separar();
        $empresa = Empresa::orderBy('id')->first();

        // Página comercial: solo la portada; el sistema no existe ahí.
        $this->get('http://agendadent.test/')->assertOk()->assertSee('http://app.agendadent.test/login', false);
        $this->get('http://agendadent.test/login')->assertNotFound();
        $this->get('http://agendadent.test/conoce')->assertNotFound();

        // Panel del staff
        $this->get('http://app.agendadent.test/')->assertRedirect('http://app.agendadent.test/login');
        $this->get('http://app.agendadent.test/login')->assertOk();
        $this->get("http://app.agendadent.test/portal/{$empresa->uuid}/ingresar")->assertNotFound();
        $this->actingAs(Usuario::where('correo', 'admin@sonrisa.demo')->first())
            ->get('http://app.agendadent.test/')->assertOk();

        // Portal del paciente, sin el /portal en la dirección
        $this->get('http://pacientes.agendadent.test/')->assertOk()->assertSee('enlace que te envió tu clínica');
        $this->get("http://pacientes.agendadent.test/{$empresa->uuid}/ingresar")->assertOk()->assertSee('Portal del paciente');
        $this->get("http://pacientes.agendadent.test/{$empresa->uuid}")->assertRedirect("http://pacientes.agendadent.test/{$empresa->uuid}/ingresar");
        $this->get('http://pacientes.agendadent.test/login')->assertNotFound();
        $this->assertSame("http://pacientes.agendadent.test/{$empresa->uuid}/ingresar", route('portal.ingresar', $empresa->uuid));
    }
}
