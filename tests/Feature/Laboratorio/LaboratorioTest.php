<?php

namespace Tests\Feature\Laboratorio;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Agenda\Modelos\Sillon;
use App\Domain\Gastos\Modelos\Gasto;
use App\Domain\Laboratorio\Modelos\Laboratorio;
use App\Domain\Laboratorio\Modelos\OrdenLaboratorio;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LaboratorioTest extends TestCase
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

    public function test_orden_completa_con_reenvio_gasto_y_cita_de_instalacion(): void
    {
        $this->como('recepcion@sonrisa.demo')->post('/laboratorio/laboratorios', ['razon_social' => 'Lab Prueba SAC', 'ruc' => '20111111111', 'dias_entrega_promedio' => 5])->assertRedirect();
        $lab = $this->en(fn () => Laboratorio::first());
        $paciente = $this->en(fn () => Paciente::orderBy('id')->first());

        $this->como('dra.ana@sonrisa.demo')->post('/laboratorio/ordenes', [
            'paciente' => $paciente->uuid, 'laboratorio' => $lab->uuid, 'tipo_trabajo' => 'corona_zirconio',
            'piezas_fdi' => '11, 21', 'especificaciones' => 'Color A2, hombro', 'costo' => 350, 'enviar' => 1,
        ])->assertRedirect();
        $orden = $this->en(fn () => OrdenLaboratorio::first());
        $this->assertSame('OL-000001', $orden->numero);
        $this->assertSame('enviada', $orden->estado);
        $this->assertNotNull($orden->prometido_para_el);

        // No se agenda la instalación antes de que llegue el trabajo.
        $profesional = $this->en(fn () => Profesional::first());
        $sillon = $this->en(fn () => Sillon::first());
        $cita = ['paciente' => $paciente->uuid, 'profesional' => $profesional->uuid, 'sillon' => $sillon->uuid,
            'fecha' => now()->addDays(20)->format('Y-m-d'), 'hora' => '07:05', 'duracion' => 30, 'orden' => $orden->uuid];
        $this->como('recepcion@sonrisa.demo')->post('/agenda/citas', $cita)->assertSessionHasErrors('orden');

        // Transición inválida.
        $this->post("/laboratorio/ordenes/{$orden->uuid}/estado", ['estado' => 'instalada'])->assertSessionHasErrors('estado');
        $this->post("/laboratorio/ordenes/{$orden->uuid}/estado", ['estado' => 'recibida'])->assertSessionHasNoErrors();

        // No sirvió: se reenvía y la nueva orden queda ligada.
        $this->post("/laboratorio/ordenes/{$orden->uuid}/reenviar", ['motivo' => 'Color no coincide'])->assertRedirect();
        $nueva = $this->en(fn () => OrdenLaboratorio::where('reenvio_de_id', $orden->id)->first());
        $this->assertSame('OL-000002', $nueva->numero);
        $this->assertSame('reenviada', $orden->fresh()->estado);
        $this->post("/laboratorio/ordenes/{$nueva->uuid}/estado", ['estado' => 'recibida'])->assertSessionHasNoErrors();

        // Ahora sí se agenda la instalación.
        $this->post('/agenda/citas', array_merge($cita, ['orden' => $nueva->uuid]))->assertSessionHasNoErrors();
        $this->assertSame($nueva->id, $this->en(fn () => Cita::latest('id')->first()->orden_laboratorio_id));

        // El costo pasa a gastos una sola vez.
        $this->post("/laboratorio/ordenes/{$orden->uuid}/gasto", ['subtotal' => 350, 'tipo_comprobante' => 'boleta', 'forma_pago' => 'transferencia'])->assertSessionHasNoErrors();
        $gasto = $this->en(fn () => Gasto::latest('id')->first());
        $this->assertSame('Laboratorio', $gasto->categoria->nombre);
        $this->post("/laboratorio/ordenes/{$orden->uuid}/gasto", ['subtotal' => 350, 'tipo_comprobante' => 'boleta', 'forma_pago' => 'transferencia'])->assertStatus(409);

        // La base de datos también impide la cita sobre un trabajo no recibido y borrar el historial.
        $otra = $this->en(fn () => OrdenLaboratorio::create(array_merge($orden->only(['sede_id', 'laboratorio_id', 'paciente_id', 'tipo_trabajo', 'especificaciones', 'creado_por_id']), ['numero' => 'OL-000099', 'estado' => 'enviada'])));
        $this->assertRechazadoPorBaseDeDatos(fn () => DB::table('cita')->where('id', $this->en(fn () => Cita::latest('id')->first()->id))->update(['orden_laboratorio_id' => $otra->id]));
        $this->assertRechazadoPorBaseDeDatos(fn () => DB::table('orden_laboratorio_evento')->delete());

        $this->get('/laboratorio')->assertOk()->assertSee('Lab Prueba SAC')->assertSee('33.3 %');
        $this->get("/laboratorio/ordenes/{$nueva->uuid}")->assertOk()->assertSee('Cita de instalación el');
    }

    public function test_permisos(): void
    {
        $this->como('admin@sonrisa.demo')->get('/laboratorio')->assertOk();
        $this->como('asistente@sonrisa.demo')->get('/laboratorio')->assertForbidden();
    }
}
