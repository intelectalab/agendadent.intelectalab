<?php

namespace Tests\Feature\Gestion;

use App\Domain\Acceso\Modelos\Usuario;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardTest extends TestCase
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

    public function test_admin_y_titular_ven_el_dashboard(): void
    {
        $this->como('admin@sonrisa.demo')->get('/dashboard')->assertOk()
            ->assertSee('Producción y cobranza')->assertSee('Ocupación de sillones')->assertSee('Embudo de presupuestos')
            ->assertSee('Cobranza esperada por cuotas')->assertSee('Requieren tu decisión')->assertSee('Insumos vencidos en stock');
        $this->como('dra.ana@sonrisa.demo')->get('/dashboard')->assertOk();
    }

    public function test_recepcion_y_asociado_no_lo_ven(): void
    {
        $this->como('recepcion@sonrisa.demo')->get('/dashboard')->assertForbidden();
        $this->como('dr.luis@sonrisa.demo')->get('/dashboard')->assertForbidden();
    }

    public function test_compara_con_el_mes_anterior_y_acepta_otro_mes(): void
    {
        $r = $this->como('admin@sonrisa.demo')->get('/dashboard');
        $actual = $r->viewData('actual');
        $this->assertEqualsWithDelta(633.33, $actual['cobrado'], 0.01);
        $this->assertSame($actual['cobrado'] - $actual['gastos'], $actual['resultado']);

        $this->como('admin@sonrisa.demo')->get('/dashboard?mes=2026-01')->assertOk()->assertSee('Enero de 2026');
        $this->como('admin@sonrisa.demo')->get('/dashboard?mes=basura')->assertOk();
    }

    public function test_solo_cuenta_datos_de_su_clinica(): void
    {
        $norte = DB::table('empresa')->where('ruc', '20999999902')->value('id');
        $pagosNorte = (float) DB::table('pago')->where('empresa_id', $norte)->sum('monto');
        $pagosTodos = (float) DB::table('pago')->sum('monto');
        $this->assertGreaterThan($pagosNorte, $pagosTodos);
        $serie = $this->como('dr.carlos@norte.demo')->get('/dashboard')->assertOk()->viewData('serie');
        $this->assertEqualsWithDelta($pagosNorte, collect($serie)->sum('cobranza'), 0.01);
    }
}
