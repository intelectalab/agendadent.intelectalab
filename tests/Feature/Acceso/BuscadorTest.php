<?php

namespace Tests\Feature\Acceso;

use App\Domain\Acceso\Modelos\Usuario;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BuscadorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ClinicasDemoSeeder::class);
        app(ContextoEmpresa::class)->limpiar();
    }

    private function como(string $correo): static
    {
        return $this->actingAs(Usuario::where('correo', $correo)->first());
    }

    public function test_encuentra_pacientes_por_nombre_documento_e_historia(): void
    {
        $this->como('recepcion@sonrisa.demo')->getJson('/buscar?q=quispe')->assertOk()->assertJsonFragment(['titulo' => 'Quispe Huamán, María Elena']);
        $this->getJson('/buscar?q=70000002')->assertJsonFragment(['titulo' => 'Ramírez Torres, Jorge Luis']);
        $this->getJson('/buscar?q=HC-000003')->assertJsonFragment(['titulo' => 'Rossi, Valentina']);
    }

    public function test_no_muestra_pacientes_de_otra_clinica(): void
    {
        $this->como('recepcion@sonrisa.demo')->getJson('/buscar?q=Mendoza')->assertOk()->assertJsonPath('pacientes', []);
    }

    public function test_los_accesos_respetan_los_permisos(): void
    {
        $this->como('recepcion@sonrisa.demo')->getJson('/buscar')->assertJsonFragment(['titulo' => 'Nueva cita'])->assertJsonMissing(['titulo' => 'Usuarios']);
        $this->como('admin@sonrisa.demo')->getJson('/buscar?q=usu')->assertJsonFragment(['titulo' => 'Usuarios']);
    }

    public function test_sin_sesion_no_responde(): void
    {
        $this->getJson('/buscar?q=quispe')->assertUnauthorized();
    }
}
