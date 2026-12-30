<?php

namespace Tests\Feature\Inventario;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\Inventario\Modelos\Lote;
use App\Domain\Inventario\Modelos\Producto;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InventarioTest extends TestCase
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

    public function test_muestra_avisos_de_minimo_vencimiento_y_vencidos(): void
    {
        $this->como('admin@sonrisa.demo')->get('/inventario')->assertOk()
            ->assertSee('Lidocaína 2% con epinefrina')->assertSee('Bajo mínimo')->assertSee('Por vencer')->assertSee('2 vencido');
    }

    public function test_ingreso_y_salida_actualizan_el_stock_y_no_permite_negativo(): void
    {
        $p = $this->en(fn () => Producto::where('nombre', 'Resina compuesta A2')->first());
        $this->como('admin@sonrisa.demo')->post("/inventario/productos/{$p->uuid}/ingreso", ['numero_lote' => 'RX-1', 'cantidad' => 10])->assertSessionHasNoErrors();
        $lote = $this->en(fn () => Lote::where('numero_lote', 'RX-1')->first());
        $this->assertSame('10.00', $lote->cantidad_disponible);

        $this->post("/inventario/lotes/{$lote->id}/movimiento", ['tipo' => 'salida', 'cantidad' => 11])->assertSessionHasErrors('cantidad');
        $this->post("/inventario/lotes/{$lote->id}/movimiento", ['tipo' => 'merma', 'cantidad' => 2])->assertSessionHasErrors('motivo');
        $this->post("/inventario/lotes/{$lote->id}/movimiento", ['tipo' => 'salida', 'cantidad' => 4])->assertSessionHasNoErrors();
        $this->assertSame('6.00', $this->en(fn () => $lote->fresh()->cantidad_disponible));
    }

    public function test_un_producto_controlado_exige_lote_y_vencimiento(): void
    {
        $p = $this->en(fn () => Producto::where('controlado', true)->first());
        $this->como('admin@sonrisa.demo')->post("/inventario/productos/{$p->uuid}/ingreso", ['cantidad' => 5])->assertSessionHasErrors('numero_lote');
    }

    public function test_la_base_no_deja_tocar_el_stock_ni_los_movimientos(): void
    {
        $lote = $this->en(fn () => Lote::first());
        $this->assertRechazadoPorBaseDeDatos(fn () => DB::table('lote')->where('id', $lote->id)->update(['cantidad_disponible' => 999]));
        $this->assertRechazadoPorBaseDeDatos(fn () => DB::table('movimiento_inventario')->where('lote_id', $lote->id)->delete());
    }

    public function test_el_consumo_de_una_atencion_usa_primero_el_lote_que_vence_antes_y_no_usa_vencidos(): void
    {
        $atencion = $this->en(fn () => Atencion::first());
        $p = $this->en(fn () => Producto::where('nombre', 'Hipoclorito de sodio 5.25%')->first());
        $this->como('dra.ana@sonrisa.demo')->post("/atenciones/{$atencion->uuid}/insumos", ['producto' => $p->uuid, 'cantidad' => 7])
            ->assertSessionHas('exito', fn ($m) => str_contains($m, 'Faltaron 1'));
        $this->assertSame('2.00', $this->en(fn () => Lote::where('numero_lote', 'HS-115')->value('cantidad_disponible')));
        $this->assertSame('0.00', $this->en(fn () => Lote::where('numero_lote', 'HS-120')->value('cantidad_disponible')));
        $this->get("/atenciones/{$atencion->uuid}")->assertSee('Insumos usados')->assertSee('Hipoclorito');
    }

    public function test_permisos_y_aislamiento(): void
    {
        $this->como('recepcion@sonrisa.demo')->get('/inventario')->assertForbidden();
        $lote = $this->en(fn () => Lote::first());
        $norte = Usuario::where('correo', 'dr.carlos@norte.demo')->first();
        DB::table('usuario_rol')->insert(['usuario_id' => $norte->id, 'rol_id' => DB::table('rol')->where('codigo', 'admin')->value('id')]);
        $this->actingAs($norte->fresh())->post("/inventario/lotes/{$lote->id}/movimiento", ['tipo' => 'salida', 'cantidad' => 1])->assertNotFound();
    }
}
