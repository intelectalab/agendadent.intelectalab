<?php

namespace Tests\Feature\Inventario;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Catalogos\Modelos\Servicio;
use App\Domain\Cobranza\Modelos\PlanTratamiento;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Domain\Inventario\Modelos\Almacen;
use App\Domain\Inventario\Modelos\Lote;
use App\Domain\Inventario\Modelos\MovimientoInventario;
use App\Domain\Inventario\Modelos\Producto;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AlmacenesEInsumosTest extends TestCase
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

    public function test_transferencia_es_un_solo_movimiento_y_respeta_el_stock(): void
    {
        $this->como('admin@sonrisa.demo')->get('/inventario/almacenes')->assertOk()->assertSee('Almacén central');
        $this->post('/inventario/almacenes', ['nombre' => 'Gabinete 1', 'tipo' => 'gabinete'])->assertSessionHasNoErrors();
        $gabinete = $this->en(fn () => Almacen::where('nombre', 'Gabinete 1')->first());
        $producto = $this->en(fn () => Producto::create(['nombre' => 'Resina A2', 'unidad_medida' => 'unidad']));

        $this->post("/inventario/productos/{$producto->uuid}/ingreso", ['cantidad' => 10, 'numero_lote' => 'R1', 'costo_unitario' => 5])->assertSessionHasNoErrors();
        $central = $this->en(fn () => Lote::where('producto_id', $producto->id)->first());
        $this->assertSame('central', $this->en(fn () => $central->almacen->tipo));

        $this->post("/inventario/lotes/{$central->id}/transferir", ["destino" => $gabinete->uuid, "cantidad" => 4])->assertSessionHasNoErrors()->assertRedirect();
        $this->post("/inventario/lotes/{$central->id}/transferir", ['destino' => $gabinete->uuid, 'cantidad' => 40])->assertSessionHasErrors('cantidad');
        $enGabinete = $this->en(fn () => Lote::where('almacen_id', $gabinete->id)->first());
        $this->assertEquals(6, $this->en(fn () => $central->fresh()->cantidad_disponible));
        $this->assertEquals(4, $enGabinete->cantidad_disponible);
        $this->assertSame('R1', $enGabinete->numero_lote);
        $this->assertEquals(1, $this->en(fn () => MovimientoInventario::where('tipo', 'transferencia')->count()));

        // El total de la sede no cambia; por almacén sí.
        $this->get('/inventario')->assertSee('Resina A2');
        $this->get("/inventario/productos/{$producto->uuid}")->assertOk()->assertSee('Almacén central → Gabinete 1');

        // Un lote no cambia de almacén a mano; una transferencia con lotes de otro producto, tampoco.
        $this->assertRechazadoPorBaseDeDatos(fn () => $this->en(fn () => DB::table('lote')->where('id', $enGabinete->id)->update(['almacen_id' => $central->almacen_id])));
        $otro = $this->en(fn () => Lote::create(['producto_id' => Producto::create(['nombre' => 'Otro', 'unidad_medida' => 'unidad'])->id, 'almacen_id' => $gabinete->id, 'sede_id' => $gabinete->sede_id]));
        $this->assertRechazadoPorBaseDeDatos(fn () => $this->en(fn () => MovimientoInventario::create(['lote_id' => $central->id, 'lote_destino_id' => $otro->id, 'tipo' => 'transferencia', 'cantidad' => 1, 'almacen_origen_id' => $central->almacen_id, 'almacen_destino_id' => $gabinete->id, 'usuario_id' => Usuario::first()->id])));

        // Mínimo por almacén: el gabinete avisa con su propio umbral.
        $this->post("/inventario/productos/{$producto->uuid}/minimos", ['minimos' => [$gabinete->uuid => 5]])->assertSessionHasNoErrors();
        $this->get('/inventario?almacen='.$gabinete->uuid.'&ver=alertas')->assertSee('Resina A2');
    }

    public function test_receta_de_insumos_se_descuenta_al_marcar_hecho_desde_el_gabinete(): void
    {
        $hoy = now(config('agendadent.zona_horaria'))->toDateString();
        $pro = $this->en(fn () => Servicio::where('codigo', 'PRO-01')->first());
        $producto = $this->en(fn () => Producto::create(['nombre' => 'Pasta profiláctica', 'unidad_medida' => 'unidad']));
        $opcional = $this->en(fn () => Producto::create(['nombre' => 'Flúor', 'unidad_medida' => 'unidad']));

        $this->como('admin@sonrisa.demo')->post("/servicios/{$pro->uuid}/insumos", ['producto' => $producto->uuid, 'cantidad' => 2, 'obligatorio' => 1])->assertSessionHasNoErrors();
        $this->post("/servicios/{$pro->uuid}/insumos", ['producto' => $opcional->uuid, 'cantidad' => 1])->assertSessionHasNoErrors();
        $this->post("/inventario/productos/{$producto->uuid}/ingreso", ['cantidad' => 10, 'costo_unitario' => 3])->assertSessionHasNoErrors();

        $paciente = $this->en(fn () => Paciente::orderBy('id')->skip(2)->first());
        $this->como('dra.ana@sonrisa.demo')->post("/pacientes/{$paciente->uuid}/planes", ['titulo' => 'Profilaxis', 'items' => [['servicio' => $pro->uuid, 'pieza_fdi' => '', 'cantidad' => 1, 'precio_unitario' => 100]]]);
        $plan = $this->en(fn () => PlanTratamiento::latest('id')->first());
        $item = $this->en(fn () => $plan->items()->first());
        $this->como('recepcion@sonrisa.demo')->post("/planes/{$plan->uuid}/aceptar", ['items' => [$item->id], 'cuotas' => 1, 'primer_vencimiento' => $hoy]);

        $ana = $this->en(fn () => Profesional::where('apellidos', 'like', 'Torres%')->first());
        $this->como('dra.ana@sonrisa.demo')->post("/planes/{$plan->uuid}/items/{$item->id}/ejecutar", ['profesional' => $ana->uuid, 'fecha' => $hoy])
            ->assertRedirect("/planes/{$plan->uuid}/items/{$item->id}/insumos");
        $central = $this->en(fn () => Almacen::where('tipo', 'central')->first());
        $this->get("/planes/{$plan->uuid}/items/{$item->id}/insumos")->assertOk()->assertSee('Pasta profiláctica');

        // El obligatorio no se confirma en cero; el opcional sí.
        $this->post("/planes/{$plan->uuid}/items/{$item->id}/insumos", ['almacen' => $central->uuid, 'cantidades' => [$producto->uuid => 0, $opcional->uuid => 0]])->assertSessionHasErrors();
        $this->post("/planes/{$plan->uuid}/items/{$item->id}/insumos", ['almacen' => $central->uuid, 'cantidades' => [$producto->uuid => 3, $opcional->uuid => 0]])->assertSessionHasNoErrors();
        $this->assertEquals(7, $this->en(fn () => Lote::where('producto_id', $producto->id)->sum('cantidad_disponible')));
        $this->assertNotNull($this->en(fn () => $item->fresh()->insumos_registrados_en));
        $this->post("/planes/{$plan->uuid}/items/{$item->id}/insumos", ['almacen' => $central->uuid, 'cantidades' => [$producto->uuid => 3]])->assertSessionHasErrors('cantidades');

        // El costo de esos insumos es del ítem, sin prorrateo (margen y comisiones).
        $this->assertEquals(9.0, $this->en(fn () => app(\App\Domain\Comisiones\Acciones\CalcularComisiones::class)->costoInsumos($item->fresh())));

        // Avance: 100 % clínico, 0 % pagado.
        $this->get("/planes/{$plan->uuid}")->assertSee('100 %', false);
    }
}
