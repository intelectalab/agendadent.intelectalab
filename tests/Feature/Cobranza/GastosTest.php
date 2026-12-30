<?php

namespace Tests\Feature\Cobranza;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Caja\Modelos\SesionCaja;
use App\Domain\Gastos\Modelos\CategoriaGasto;
use App\Domain\Gastos\Modelos\Gasto;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GastosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ClinicasDemoSeeder::class);
        app(ContextoEmpresa::class)->limpiar();
    }

    private function en(callable $f): mixed
    {
        return app(ContextoEmpresa::class)->ejecutarComo(DB::table('empresa')->where('ruc', '20999999901')->value('id'), $f);
    }

    private function como(string $correo): static
    {
        return $this->actingAs(Usuario::where('correo', $correo)->first());
    }

    private function datos(array $extra = []): array
    {
        return $extra + [
            'categoria_id' => $this->en(fn () => CategoriaGasto::where('nombre', 'Otros')->value('id')),
            'proveedor_nombre' => 'Bodega', 'tipo_comprobante' => 'boleta', 'emitido_el' => now('America/Lima')->toDateString(),
            'subtotal' => '20.00', 'igv' => '0', 'forma_pago' => 'efectivo', 'pagado' => '1', 'desde_caja' => '1',
        ];
    }

    public function test_un_gasto_desde_caja_descuenta_del_efectivo_esperado(): void
    {
        $this->como('recepcion@sonrisa.demo')->post('/caja/abrir', ['monto_apertura' => '200.00'])->assertRedirect();
        $sesion = $this->en(fn () => SesionCaja::where('estado', 'abierta')->first());

        $this->post('/gastos', $this->datos())->assertRedirect(route('caja.index'));
        $this->assertSame(180.0, $this->en(fn () => $sesion->fresh()->montosSistema()['efectivo']));

        $this->get('/caja')->assertSee('Gasto · Bodega');
    }

    public function test_no_saca_de_la_caja_mas_de_lo_que_hay_ni_sin_caja_abierta(): void
    {
        $this->como('recepcion@sonrisa.demo')->post('/gastos', $this->datos())->assertSessionHasErrors('desde_caja');
        $this->post('/caja/abrir', ['monto_apertura' => '10.00']);
        $this->post('/gastos', $this->datos())->assertSessionHasErrors('desde_caja');
    }

    public function test_la_base_rechaza_un_total_que_no_cuadra_y_la_anulacion_sin_motivo(): void
    {
        $g = $this->en(fn () => Gasto::first());
        $this->assertRechazadoPorBaseDeDatos(fn () => DB::table('gasto')->where('id', $g->id)->update(['total' => 1]));
        $this->assertRechazadoPorBaseDeDatos(fn () => DB::table('gasto')->where('id', $g->id)->update(['estado' => 'anulado']));
    }

    public function test_un_gasto_de_una_caja_cerrada_no_se_anula(): void
    {
        $this->como('recepcion@sonrisa.demo')->post('/caja/abrir', ['monto_apertura' => '100.00']);
        $this->post('/gastos', $this->datos());
        $sesion = $this->en(fn () => SesionCaja::where('estado', 'abierta')->first());
        $this->post("/caja/{$sesion->uuid}/cerrar", ['contado' => ['efectivo' => '80.00']])->assertRedirect();
        $gasto = $this->en(fn () => Gasto::where('sesion_caja_id', $sesion->id)->first());

        $this->post("/gastos/{$gasto->uuid}/anular", ['motivo' => 'error'])->assertSessionHasErrors('motivo');
        $this->assertRechazadoPorBaseDeDatos(fn () => DB::table('gasto')->where('id', $gasto->id)->update(['estado' => 'anulado', 'motivo_anulacion' => 'x']));
    }

    public function test_listado_y_comparacion_con_el_mes_anterior_segun_permisos(): void
    {
        $this->como('admin@sonrisa.demo')->get('/gastos')->assertOk()->assertSee('Inmobiliaria Los Olivos')->assertSee('Por categoría');
        $this->como('recepcion@sonrisa.demo')->get('/gastos')->assertForbidden();
        $this->como('admin@sonrisa.demo')->post('/gastos', $this->datos(['proveedor_nombre' => 'Proveedor Solo Sonrisa', 'pagado' => '0', 'desde_caja' => '0']))->assertSessionHasNoErrors();
        $this->como('dr.carlos@norte.demo')->get('/gastos')->assertOk()->assertDontSee('Proveedor Solo Sonrisa');
    }

    public function test_anular_conserva_el_gasto_con_su_motivo(): void
    {
        $g = $this->en(fn () => Gasto::where('estado', 'registrado')->first());
        $this->como('admin@sonrisa.demo')->post("/gastos/{$g->uuid}/anular", ['motivo' => 'Duplicado'])->assertSessionHasNoErrors();
        $this->assertSame('anulado', $this->en(fn () => $g->fresh()->estado));
    }
}
