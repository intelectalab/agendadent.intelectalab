<?php

namespace Tests\Feature\Cobranza;

use App\Domain\Caja\Modelos\SesionCaja;
use App\Domain\Catalogos\Modelos\Servicio;
use App\Domain\Cobranza\Modelos\Cuota;
use App\Domain\Cobranza\Modelos\Pago;
use App\Domain\Cobranza\Modelos\PlanItem;
use App\Domain\Cobranza\Modelos\PlanTratamiento;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CobranzaYCajaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ClinicasDemoSeeder::class);
        app(ContextoEmpresa::class)->limpiar();
    }

    private function en(string $ruc, callable $f): mixed
    {
        return app(ContextoEmpresa::class)->ejecutarComo(DB::table('empresa')->where('ruc', $ruc)->value('id'), $f);
    }

    private function sonrisa(callable $f): mixed
    {
        return $this->en('20999999901', $f);
    }

    private function crearPlanPorPantalla(Paciente $paciente, array $items): PlanTratamiento
    {
        $this->comoUsuario('dra.ana@sonrisa.demo')->post("/pacientes/{$paciente->uuid}/planes", [
            'titulo' => 'Plan de prueba',
            'items' => $items,
        ])->assertSessionHasNoErrors();

        return $this->sonrisa(fn () => PlanTratamiento::latest('id')->first());
    }

    private function servicio(string $codigo): Servicio
    {
        return $this->sonrisa(fn () => Servicio::where('codigo', $codigo)->first());
    }

    // --- Servicios (2.8)

    public function test_un_servicio_exige_elegir_la_afectacion_al_igv(): void
    {
        $this->comoUsuario('dra.ana@sonrisa.demo')->post('/servicios', [
            'codigo' => 'NUE-01', 'nombre' => 'Nuevo', 'precio_lista' => 100,
        ])->assertSessionHasErrors('tipo_afectacion_igv');

        $this->post('/servicios', ['codigo' => 'NUE-01', 'nombre' => 'Nuevo', 'precio_lista' => 100, 'tipo_afectacion_igv' => '20', 'activo' => 1])
            ->assertRedirect('/servicios');
        $this->assertSame('20', $this->sonrisa(fn () => Servicio::where('codigo', 'NUE-01')->value('tipo_afectacion_igv')));
    }

    public function test_recepcion_no_administra_servicios(): void
    {
        $this->comoUsuario('recepcion@sonrisa.demo')->get('/servicios')->assertForbidden();
    }

    // --- Planes

    public function test_crea_un_plan_y_exige_pieza_cuando_el_servicio_la_requiere(): void
    {
        $paciente = $this->sonrisa(fn () => Paciente::orderBy('id')->skip(2)->first());
        $this->comoUsuario('dra.ana@sonrisa.demo')->post("/pacientes/{$paciente->uuid}/planes", [
            'titulo' => 'Sin pieza',
            'items' => [['servicio' => $this->servicio('RES-01')->uuid, 'pieza_fdi' => '', 'cantidad' => 1, 'precio_unitario' => 150]],
        ])->assertSessionHasErrors('items.0.pieza_fdi');

        $plan = $this->crearPlanPorPantalla($paciente, [
            ['servicio' => $this->servicio('RES-01')->uuid, 'pieza_fdi' => 16, 'cantidad' => 2, 'precio_unitario' => 140],
            ['servicio' => $this->servicio('PRO-01')->uuid, 'pieza_fdi' => '', 'cantidad' => 1, 'precio_unitario' => 120],
        ]);
        $this->assertSame('borrador', $plan->estado);
        $this->assertSame('400.00', $this->sonrisa(fn () => $plan->load('items')->totalPresupuesto()));
    }

    public function test_rechaza_una_pieza_que_no_existe_en_fdi(): void
    {
        $paciente = $this->sonrisa(fn () => Paciente::orderBy('id')->first());
        $this->comoUsuario('dra.ana@sonrisa.demo')->post("/pacientes/{$paciente->uuid}/planes", [
            'titulo' => 'Pieza inválida',
            'items' => [['servicio' => $this->servicio('RES-01')->uuid, 'pieza_fdi' => 19, 'cantidad' => 1, 'precio_unitario' => 150]],
        ])->assertSessionHasErrors('items.0.pieza_fdi');
    }

    public function test_aceptar_genera_cuotas_que_suman_exactamente_el_total(): void
    {
        $paciente = $this->sonrisa(fn () => Paciente::orderBy('id')->skip(2)->first());
        $plan = $this->crearPlanPorPantalla($paciente, [
            ['servicio' => $this->servicio('PRO-01')->uuid, 'pieza_fdi' => '', 'cantidad' => 1, 'precio_unitario' => 100],
        ]);
        $item = $this->sonrisa(fn () => $plan->items()->first());

        $this->comoUsuario('recepcion@sonrisa.demo')->post("/planes/{$plan->uuid}/aceptar", [
            'items' => [$item->id], 'cuotas' => 3, 'primer_vencimiento' => '2027-01-15',
        ])->assertSessionHasNoErrors();

        $cuotas = $this->sonrisa(fn () => Cuota::where('plan_tratamiento_id', $plan->id)->orderBy('numero')->get());
        $this->assertSame(['33.33', '33.33', '33.34'], $cuotas->pluck('monto')->all());
        $this->assertSame(['2027-01-15', '2027-02-15', '2027-03-15'], $cuotas->map(fn ($c) => $c->vence_el->toDateString())->all());
        $this->assertSame('aceptado_total', $plan->fresh()->estado);
    }

    public function test_aceptacion_parcial_cobra_solo_lo_aceptado(): void
    {
        $paciente = $this->sonrisa(fn () => Paciente::orderBy('id')->skip(1)->first());
        $plan = $this->sonrisa(fn () => PlanTratamiento::where('estado', 'borrador')->first());
        $aceptado = $this->sonrisa(fn () => $plan->items()->first());

        $this->comoUsuario('recepcion@sonrisa.demo')->post("/planes/{$plan->uuid}/aceptar", [
            'items' => [$aceptado->id], 'cuotas' => 1, 'primer_vencimiento' => '2027-01-15',
        ]);

        $plan = $this->sonrisa(fn () => $plan->fresh(['items', 'cuotas']));
        $this->assertSame('aceptado_parcial', $plan->estado);
        $this->assertSame('120.00', $plan->monto_total);
        $this->assertSame(['aceptado', 'rechazado', 'rechazado'], $plan->items->pluck('estado')->all());
    }

    public function test_el_precio_queda_congelado_en_la_base_de_datos_al_aceptar(): void
    {
        $this->sonrisa(function () {
            $item = PlanItem::whereHas('plan', fn ($q) => $q->where('estado', 'aceptado_total'))->first();
            $this->assertRechazadoPorBaseDeDatos(fn () => $item->update(['precio_unitario' => 1]), 'precio congelado');
            $this->assertRechazadoPorBaseDeDatos(fn () => $item->delete(), 'precio congelado');
        });
    }

    public function test_cambiar_el_precio_de_lista_no_altera_un_plan_aceptado(): void
    {
        $this->comoUsuario('dra.ana@sonrisa.demo');
        $servicio = $this->servicio('COR-01');
        $this->put("/servicios/{$servicio->uuid}", [
            'codigo' => 'COR-01', 'nombre' => $servicio->nombre, 'precio_lista' => 1500, 'tipo_afectacion_igv' => '10', 'activo' => 1, 'requiere_pieza' => 1,
        ])->assertRedirect();

        $precio = $this->sonrisa(fn () => PlanItem::where('procedimiento_id', $servicio->id)->first()->precio_unitario);
        $this->assertSame('1200.00', $precio);
    }

    public function test_un_plan_aceptado_no_se_edita_por_pantalla(): void
    {
        $plan = $this->sonrisa(fn () => PlanTratamiento::where('estado', 'aceptado_total')->first());
        $this->comoUsuario('dra.ana@sonrisa.demo')->get("/planes/{$plan->uuid}/editar")->assertStatus(409);
    }

    public function test_no_se_anula_un_plan_con_pagos(): void
    {
        $plan = $this->sonrisa(fn () => PlanTratamiento::where('estado', 'aceptado_total')->first());
        $this->comoUsuario('recepcion@sonrisa.demo')->post("/planes/{$plan->uuid}/anular")->assertStatus(409);
    }

    // --- Pagos (2.7) y caja (2.15)

    public function test_pago_con_tarjeta_se_aplica_a_la_cuota_mas_antigua_y_el_saldo_se_deriva(): void
    {
        $paciente = $this->sonrisa(fn () => Paciente::orderBy('id')->first());
        $this->comoUsuario('recepcion@sonrisa.demo')->post("/pacientes/{$paciente->uuid}/pagos", [
            'monto' => 700, 'medio' => 'tarjeta', 'referencia' => '123456',
        ])->assertRedirect();

        $this->sonrisa(function () {
            $plan = PlanTratamiento::where('estado', 'aceptado_total')->with('cuotas')->first();
            $estados = $plan->cuotas->pluck('estado')->all();
            $this->assertSame(['pagada', 'pagada', 'parcial'], $estados);
            $this->assertSame(566.67, $plan->saldo());
            $this->assertFalse(\Schema::hasColumn('cuota', 'saldo'), 'El saldo no se almacena (2.7)');
        });
    }

    public function test_no_recibe_mas_que_la_deuda(): void
    {
        $paciente = $this->sonrisa(fn () => Paciente::orderBy('id')->first());
        $this->comoUsuario('recepcion@sonrisa.demo')->post("/pacientes/{$paciente->uuid}/pagos", [
            'monto' => 5000, 'medio' => 'tarjeta', 'referencia' => '1',
        ])->assertSessionHasErrors('monto');
    }

    public function test_efectivo_sin_caja_abierta_se_rechaza_en_pantalla_y_en_la_base(): void
    {
        $paciente = $this->sonrisa(fn () => Paciente::orderBy('id')->first());
        $this->comoUsuario('recepcion@sonrisa.demo')->post("/pacientes/{$paciente->uuid}/pagos", ['monto' => 10, 'medio' => 'efectivo'])
            ->assertSessionHasErrors('medio');

        $this->sonrisa(fn () => $this->assertRechazadoPorBaseDeDatos(fn () => Pago::create([
            'sede_id' => DB::table('sede')->where('empresa_id', $paciente->empresa_id)->value('id'), 'paciente_id' => $paciente->id,
            'medio' => 'efectivo', 'monto' => 10, 'recibido_en' => now(), 'numero_constancia' => 999,
            'usuario_id' => DB::table('usuario')->where('correo', 'recepcion@sonrisa.demo')->value('id'),
        ]), 'sin sesión de caja abierta'));
    }

    public function test_un_pago_no_se_modifica_ni_se_borra(): void
    {
        $this->sonrisa(function () {
            $pago = Pago::first();
            $this->assertRechazadoPorBaseDeDatos(fn () => $pago->update(['monto' => 1]), 'append-only');
            $this->assertRechazadoPorBaseDeDatos(fn () => $pago->delete(), 'append-only');
        });
    }

    public function test_flujo_completo_de_caja_con_descuadre_y_motivo(): void
    {
        $paciente = $this->sonrisa(fn () => Paciente::orderBy('id')->first());
        $this->comoUsuario('recepcion@sonrisa.demo')->post('/caja/abrir', ['monto_apertura' => 50])->assertRedirect('/caja');
        $this->post('/caja/abrir', ['monto_apertura' => 50])->assertSessionHasErrors('monto_apertura');

        $this->post("/pacientes/{$paciente->uuid}/pagos", ['monto' => 100, 'medio' => 'efectivo'])->assertRedirect();
        $this->post("/pacientes/{$paciente->uuid}/pagos", ['monto' => 200, 'medio' => 'transferencia', 'referencia' => 'OP-1'])->assertRedirect();

        $sesion = $this->sonrisa(fn () => SesionCaja::where('estado', 'abierta')->first());
        $this->assertSame(['efectivo' => 150.0, 'transferencia' => 200.0], $this->sonrisa(fn () => $sesion->montosSistema()));

        // Faltan 10 soles: sin motivo no cierra; con motivo, cierra igual.
        $this->post("/caja/{$sesion->uuid}/cerrar", ['contado' => ['efectivo' => 140, 'transferencia' => 200]])->assertSessionHasErrors('motivo');
        $this->post("/caja/{$sesion->uuid}/cerrar", ['contado' => ['efectivo' => 140, 'transferencia' => 200], 'motivo' => 'Vuelto mal dado'])
            ->assertRedirect("/caja/sesiones/{$sesion->uuid}");

        $sesion = $this->sonrisa(fn () => $sesion->fresh('arqueos'));
        $this->assertSame('cerrada', $sesion->estado);
        $this->assertSame(-10.0, $sesion->diferenciaTotal());
        $this->get('/caja/historial')->assertSee('-10.00');
    }

    public function test_una_caja_cerrada_no_acepta_cambios_ni_pagos(): void
    {
        $this->sonrisa(function () {
            $sesion = SesionCaja::where('estado', 'cerrada')->first();
            $this->assertRechazadoPorBaseDeDatos(fn () => $sesion->update(['monto_apertura' => 0]), 'sesion_caja cerrada');
            $this->assertRechazadoPorBaseDeDatos(fn () => Pago::create([
                'sede_id' => $sesion->sede_id, 'paciente_id' => Paciente::first()->id, 'sesion_caja_id' => $sesion->id,
                'medio' => 'tarjeta', 'monto' => 10, 'recibido_en' => now(), 'numero_constancia' => 998,
                'usuario_id' => $sesion->usuario_apertura_id,
            ]), 'no está abierta');
        });
    }

    public function test_la_base_impide_aplicar_mas_que_el_saldo_de_una_cuota(): void
    {
        $this->sonrisa(function () {
            $cuota = Cuota::where('estado', 'pagada')->first();
            $pago = Pago::first();
            $this->assertRechazadoPorBaseDeDatos(fn () => $pago->aplicaciones()->create(['cuota_id' => $cuota->id, 'monto' => 1]), 'supera');
        });
    }

    public function test_el_odontologo_no_cobra_ni_abre_caja(): void
    {
        $paciente = $this->sonrisa(fn () => Paciente::orderBy('id')->first());
        $this->comoUsuario('dra.ana@sonrisa.demo')->get("/pacientes/{$paciente->uuid}/pagos/nuevo")->assertForbidden();
        $this->get('/caja')->assertForbidden();
        $this->get('/caja/historial')->assertOk();
    }

    public function test_planes_y_pagos_aislados_entre_clinicas(): void
    {
        $plan = $this->sonrisa(fn () => PlanTratamiento::first());
        $pago = $this->sonrisa(fn () => Pago::first());
        $this->actingAs(\App\Domain\Acceso\Modelos\Usuario::where('correo', 'dr.carlos@norte.demo')->first());
        $this->get("/planes/{$plan->uuid}")->assertNotFound();
        $this->get("/pagos/{$pago->uuid}")->assertNotFound();
    }

    public function test_la_constancia_muestra_la_aplicacion(): void
    {
        $pago = $this->sonrisa(fn () => Pago::first());
        $this->comoUsuario('recepcion@sonrisa.demo')->get("/pagos/{$pago->uuid}")
            ->assertOk()->assertSee('CP-000001')->assertSee('No es un comprobante de pago electrónico');
    }
}
