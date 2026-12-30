<?php

namespace Tests\Feature\Gestion;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Catalogos\Modelos\Servicio;
use App\Domain\Cobranza\Modelos\PlanTratamiento;
use App\Domain\Comisiones\Modelos\Liquidacion;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Domain\Laboratorio\Modelos\Laboratorio;
use App\Domain\Laboratorio\Modelos\OrdenLaboratorio;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ComisionesTest extends TestCase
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

    public function test_reglas_base_neta_devengo_al_cobrar_y_liquidaciones(): void
    {
        $hoy = now(config('agendadent.zona_horaria'))->toDateString();
        $luis = $this->en(fn () => Profesional::where('es_asociado', true)->first());
        $this->assertSame('Herrera Campos', $luis->apellidos);
        $pro = $this->en(fn () => Servicio::where('codigo', 'PRO-01')->first());
        $bla = $this->en(fn () => Servicio::where('codigo', 'BLA-01')->first());
        $paciente = $this->en(fn () => Paciente::orderBy('id')->skip(2)->first());

        $this->como('dra.ana@sonrisa.demo')->post("/pacientes/{$paciente->uuid}/planes", ['titulo' => 'Plan', 'items' => [
            ['servicio' => $pro->uuid, 'pieza_fdi' => '', 'cantidad' => 1, 'precio_unitario' => 200],
            ['servicio' => $bla->uuid, 'pieza_fdi' => '', 'cantidad' => 1, 'precio_unitario' => 800],
        ]])->assertSessionHasNoErrors();
        $plan = $this->en(fn () => PlanTratamiento::latest('id')->first());
        [$iPro, $iBla] = $this->en(fn () => $plan->items()->orderBy('id')->get()->all());
        $this->como('recepcion@sonrisa.demo')->post("/planes/{$plan->uuid}/aceptar", ['items' => [$iPro->id, $iBla->id], 'cuotas' => 2, 'primer_vencimiento' => now()->addMonth()->toDateString()])->assertSessionHasNoErrors();

        // Reglas: general 40 % neto de laboratorio; para Luis en blanqueamiento, 50 % al cobrar.
        $this->como('admin@sonrisa.demo')->post('/comisiones/reglas', ['modo' => 'porcentaje', 'valor' => 40, 'base' => 'neto_de_laboratorio', 'devengue' => 'al_ejecutar', 'vigente_desde' => now()->subYear()->toDateString()])->assertSessionHasNoErrors();
        $this->post('/comisiones/reglas', ['profesional' => $luis->uuid, 'servicio' => $bla->id, 'modo' => 'porcentaje', 'valor' => 50, 'base' => 'bruto', 'devengue' => 'al_cobrar', 'vigente_desde' => now()->subYear()->toDateString()])->assertSessionHasNoErrors();
        $this->post('/comisiones/reglas', ['modo' => 'porcentaje', 'valor' => 140, 'base' => 'bruto', 'devengue' => 'al_ejecutar', 'vigente_desde' => $hoy])->assertSessionHasErrors('valor');

        // Laboratorio de 50 ligado a la profilaxis.
        $this->en(fn () => OrdenLaboratorio::create(['sede_id' => DB::table('sede')->where('empresa_id', $plan->empresa_id)->value('id'), 'laboratorio_id' => Laboratorio::create(['razon_social' => 'Lab'])->id,
            'paciente_id' => $paciente->id, 'plan_item_id' => $iPro->id, 'numero' => 'OL-000001', 'tipo_trabajo' => 'otro', 'especificaciones' => 'x', 'costo' => 50, 'estado' => 'recibida', 'creado_por_id' => Usuario::where('correo', 'admin@sonrisa.demo')->value('id')]));

        // Se ejecutan los dos y el paciente paga la mitad.
        foreach ([$iPro, $iBla] as $i) {
            $this->como('dra.ana@sonrisa.demo')->post("/planes/{$plan->uuid}/items/{$i->id}/ejecutar", ['profesional' => $luis->uuid, 'fecha' => $hoy])->assertSessionHasNoErrors();
        }
        $this->post("/planes/{$plan->uuid}/items/{$iPro->id}/ejecutar", ['profesional' => $luis->uuid, 'fecha' => $hoy])->assertStatus(409);
        $this->como('recepcion@sonrisa.demo')->post("/pacientes/{$paciente->uuid}/pagos", ['monto' => 500, 'medio' => 'tarjeta', 'referencia' => '1'])->assertRedirect();

        // (200 - 50) x 40 % = 60, más 800 x 50 % x 50 % cobrado = 200.
        $this->como('admin@sonrisa.demo')->get("/comisiones/profesionales/{$luis->id}")->assertOk()->assertSee('S/ 260.00');
        $this->post("/comisiones/profesionales/{$luis->id}/liquidar", ['desde' => substr($hoy, 0, 8).'01', 'hasta' => $hoy])->assertRedirect();
        $liq = $this->en(fn () => Liquidacion::first());
        $this->assertSame('260.00', $liq->monto_total);
        $this->post("/comisiones/profesionales/{$luis->id}/liquidar", ['desde' => $hoy, 'hasta' => $hoy])->assertStatus(409);

        // Paga el resto: solo queda la otra mitad del blanqueamiento.
        $this->como('recepcion@sonrisa.demo')->post("/pacientes/{$paciente->uuid}/pagos", ['monto' => 500, 'medio' => 'tarjeta', 'referencia' => '2'])->assertRedirect();
        $this->como('admin@sonrisa.demo')->post("/comisiones/profesionales/{$luis->id}/liquidar", ['desde' => $hoy, 'hasta' => $hoy])->assertRedirect();
        $this->assertSame('200.00', $this->en(fn () => Liquidacion::where('numero', 2)->value('monto_total')));

        // La liquidación no se reescribe ni se borra; el asociado ve lo suyo, no lo de otros.
        $this->assertRechazadoPorBaseDeDatos(fn () => DB::table('liquidacion')->where('id', $liq->id)->update(['monto_total' => 1]));
        $this->assertRechazadoPorBaseDeDatos(fn () => DB::table('comision_profesional')->delete());
        $this->post("/comisiones/liquidaciones/{$liq->uuid}/pagar", ['forma_pago' => 'transferencia'])->assertSessionHasNoErrors();
        $this->post("/comisiones/liquidaciones/{$liq->uuid}/anular", ['motivo' => 'x'])->assertStatus(409);
        $this->get('/comisiones/margen')->assertOk()->assertSee('Herrera Campos');

        $this->como('dr.luis@sonrisa.demo')->get('/mis-comisiones')->assertOk()->assertSee('N.º 2')->assertSee('Mis comisiones');
        $this->get("/comisiones/liquidaciones/{$liq->uuid}")->assertOk();
        $this->get('/comisiones')->assertForbidden();
        $this->como('recepcion@sonrisa.demo')->get("/comisiones/liquidaciones/{$liq->uuid}")->assertForbidden();
    }
}
