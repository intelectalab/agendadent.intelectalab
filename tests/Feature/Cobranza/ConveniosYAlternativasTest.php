<?php

namespace Tests\Feature\Cobranza;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Catalogos\Modelos\Servicio;
use App\Domain\Cobranza\Modelos\PlanTratamiento;
use App\Domain\Convenios\Modelos\Convenio;
use App\Domain\Convenios\Modelos\ListaPrecio;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ConveniosYAlternativasTest extends TestCase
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

    public function test_precio_de_convenio_tope_de_descuento_y_congelado(): void
    {
        $hoy = now(config('agendadent.zona_horaria'))->toDateString();
        $pro = $this->en(fn () => Servicio::where('codigo', 'PRO-01')->first());
        $paciente = $this->en(fn () => Paciente::orderBy('id')->skip(2)->first());

        $this->como('admin@sonrisa.demo')->get('/aranceles')->assertOk();
        $this->post('/aranceles/umbral', ['umbral' => 15])->assertSessionHasNoErrors();
        $this->post('/aranceles/listas', ['nombre' => 'Convenio Minera', 'tipo' => 'convenio_corporativo', 'vigente_desde' => $hoy])->assertSessionHasNoErrors();
        $lista = $this->en(fn () => ListaPrecio::where('nombre', 'Convenio Minera')->first());
        $this->put("/aranceles/listas/{$lista->uuid}", ['precios' => [$pro->uuid => ['precio' => 90, 'descuento' => 10]]])->assertSessionHasNoErrors();
        $this->post('/aranceles/convenios', ['nombre' => 'Minera Andina', 'tipo' => 'convenio_corporativo', 'lista' => $lista->uuid, 'ruc' => '20123456789'])->assertSessionHasNoErrors();
        $convenio = $this->en(fn () => Convenio::first());
        $this->como('recepcion@sonrisa.demo')->post("/pacientes/{$paciente->uuid}/convenio", ['convenio' => $convenio->uuid])->assertSessionHasNoErrors();

        // El formulario sugiere el precio del convenio.
        $this->como('dra.ana@sonrisa.demo')->get("/pacientes/{$paciente->uuid}/planes/nuevo")->assertOk()->assertSee('Minera Andina')->assertSee('data-precio="90.00"', false);

        // Por debajo del 10 % de descuento máximo, no.
        $this->post("/pacientes/{$paciente->uuid}/planes", ['titulo' => 'Profilaxis', 'items' => [['servicio' => $pro->uuid, 'pieza_fdi' => '', 'cantidad' => 1, 'precio_unitario' => 80]]])->assertSessionHasErrors('items.0.precio_unitario');
        $this->post("/pacientes/{$paciente->uuid}/planes", ['titulo' => 'Profilaxis', 'items' => [['servicio' => $pro->uuid, 'pieza_fdi' => '', 'cantidad' => 1, 'precio_unitario' => 85]]])->assertSessionHasNoErrors();
        $plan = $this->en(fn () => PlanTratamiento::latest('id')->first());
        $item = $this->en(fn () => $plan->items()->first());
        $this->assertSame($lista->id, $item->lista_precio_id);

        $this->como('recepcion@sonrisa.demo')->post("/planes/{$plan->uuid}/aceptar", ['items' => [$item->id], 'cuotas' => 1, 'primer_vencimiento' => $hoy])->assertSessionHasNoErrors();
        // Aceptado: ni el precio ni la lista que lo originó cambian aunque la lista suba.
        $this->como('admin@sonrisa.demo')->put("/aranceles/listas/{$lista->uuid}", ['precios' => [$pro->uuid => ['precio' => 120, 'descuento' => 0]]]);
        $this->assertEquals(85, $this->en(fn () => $item->fresh()->precio_unitario));
        $this->assertRechazadoPorBaseDeDatos(fn () => $this->en(fn () => DB::table('plan_item')->where('id', $item->id)->update(['lista_precio_id' => null])));

        // Convenio desactivado: vuelve al particular (catálogo).
        $this->post("/aranceles/convenios/{$convenio->uuid}/estado")->assertSessionHasNoErrors();
        $this->como('dra.ana@sonrisa.demo')->get("/pacientes/{$paciente->uuid}/planes/nuevo")->assertSee('data-precio="'.$pro->precio_lista.'"', false);

        // Una sola lista particular activa: crear otra desactiva la anterior.
        $this->como('admin@sonrisa.demo')->post('/aranceles/listas', ['nombre' => 'Particular 2026', 'tipo' => 'particular', 'vigente_desde' => $hoy]);
        $this->post('/aranceles/listas', ['nombre' => 'Particular 2027', 'tipo' => 'particular', 'vigente_desde' => $hoy]);
        $this->assertSame(['Particular 2027'], $this->en(fn () => ListaPrecio::where('tipo', 'particular')->where('activa', true)->pluck('nombre')->all()));
    }

    public function test_alternativas_compiten_y_al_aceptar_una_las_demas_se_descartan(): void
    {
        $hoy = now(config('agendadent.zona_horaria'))->toDateString();
        $pro = $this->en(fn () => Servicio::where('codigo', 'PRO-01')->first());
        $paciente = $this->en(fn () => Paciente::orderBy('id')->skip(2)->first());
        $this->como('dra.ana@sonrisa.demo')->post("/pacientes/{$paciente->uuid}/planes", ['titulo' => 'Rehabilitación', 'items' => [['servicio' => $pro->uuid, 'pieza_fdi' => '', 'cantidad' => 1, 'precio_unitario' => 300]]]);
        $a = $this->en(fn () => PlanTratamiento::latest('id')->first());

        $this->post("/planes/{$a->uuid}/alternativa", ['etiqueta_nueva' => 'Opción B'])->assertSessionHasErrors('etiqueta_actual');
        $this->post("/planes/{$a->uuid}/alternativa", ['etiqueta_actual' => 'Opción A · prótesis', 'etiqueta_nueva' => 'Opción B · implante'])->assertRedirect();
        $b = $this->en(fn () => PlanTratamiento::latest('id')->first());
        $this->assertNotSame($a->id, $b->id);
        $this->assertSame($this->en(fn () => $a->fresh()->grupo_alternativas_id), $b->grupo_alternativas_id);
        $this->assertSame(1, $this->en(fn () => $b->items()->count()));

        $this->get("/planes/{$a->uuid}")->assertOk()->assertSee('Opciones ofrecidas al paciente')->assertSee('Opción B · implante');

        $itemB = $this->en(fn () => $b->items()->first());
        $this->como('recepcion@sonrisa.demo')->post("/planes/{$b->uuid}/aceptar", ['items' => [$itemB->id], 'cuotas' => 1, 'primer_vencimiento' => $hoy])->assertSessionHasNoErrors();
        $a = $this->en(fn () => $a->fresh());
        $this->assertSame('descartada', $a->estado);
        $this->assertNotNull($a->descartada_en);

        // Una descartada no se acepta ni vuelve atrás; tampoco dos aceptadas en el grupo.
        $this->assertRechazadoPorBaseDeDatos(fn () => $this->en(fn () => DB::table('plan_tratamiento')->where('id', $a->id)->update(['estado' => 'borrador'])));
        $this->como('dra.ana@sonrisa.demo')->post("/planes/{$a->uuid}/alternativa", ['etiqueta_nueva' => 'Opción C'])->assertStatus(409);

        // Avance: nada hecho aún, el plan muestra 0 % clínico.
        $this->get("/planes/{$b->uuid}")->assertSee('Avance del plan');
    }
}
