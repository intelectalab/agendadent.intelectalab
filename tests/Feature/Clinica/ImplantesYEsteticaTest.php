<?php

namespace Tests\Feature\Clinica;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Catalogos\Modelos\Servicio;
use App\Domain\Consentimientos\Modelos\PlantillaConsentimiento;
use App\Domain\Estetica\Modelos\SesionEstetica;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\Implantes\Modelos\ImplanteColocado;
use App\Domain\Inventario\Acciones\MoverInventario;
use App\Domain\Inventario\Modelos\Producto;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImplantesYEsteticaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ClinicasDemoSeeder::class);
        app(ContextoEmpresa::class)->limpiar();
        Storage::fake('local');
    }

    private function en(callable $f): mixed
    {
        return app(ContextoEmpresa::class)->ejecutarComo(DB::table('empresa')->where('ruc', '20999999901')->value('id'), $f);
    }

    private function dra(): static
    {
        return $this->actingAs(Usuario::where('correo', 'dra.ana@sonrisa.demo')->first());
    }

    private function atencion(): Atencion
    {
        $paciente = $this->en(fn () => Paciente::orderBy('id')->skip(1)->first());
        $this->dra()->post("/pacientes/{$paciente->uuid}/atenciones", ['tipo' => 'continuadora', 'motivo_consulta' => 'Procedimiento'])->assertRedirect();

        return $this->en(fn () => Atencion::latest('id')->first());
    }

    public function test_implante_exige_lote_queda_trazable_y_solo_avanza_su_estado(): void
    {
        $a = $this->atencion();
        $base = ['pieza_fdi' => 36, 'marca' => 'MarcaDemo', 'diametro_mm' => '4.1', 'longitud_mm' => '10', 'torque_insercion_ncm' => 40, 'tipo_carga' => 'diferida'];
        $this->dra()->post("/atenciones/{$a->uuid}/implantes", $base)->assertSessionHasErrors('lote');
        $this->dra()->post("/atenciones/{$a->uuid}/implantes", $base + ['lote' => 'LT-9921'])->assertSessionHasNoErrors();
        $this->dra()->post("/atenciones/{$a->uuid}/firmar");

        $im = $this->en(fn () => ImplanteColocado::first());
        $this->en(fn () => $this->assertRechazadoPorBaseDeDatos(fn () => $im->update(['lote' => 'OTRO'])));
        $this->en(fn () => $this->assertRechazadoPorBaseDeDatos(fn () => $im->delete()));

        $this->dra()->post("/implantes/{$im->uuid}/estado", ['estado' => 'fallido', 'fecha' => now()->toDateString()])->assertSessionHasErrors('motivo_falla');
        $this->dra()->post("/implantes/{$im->uuid}/estado", ['estado' => 'cargado', 'fecha' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('cargado', $this->en(fn () => $im->refresh()->estado));

        // Control en una atención posterior y consulta inversa por lote.
        $b = $this->atencion();
        $this->dra()->post("/atenciones/{$b->uuid}/implantes/{$im->uuid}/controles", ['estabilidad' => 'firme', 'profundidad_sondaje_mm' => 3])->assertSessionHasNoErrors();
        $this->dra()->get('/trazabilidad-lotes?lote=lt-9921')->assertOk()->assertSee('MarcaDemo');
        $this->dra()->get("/pacientes/{$im->paciente->uuid}/pasaporte-implantes")->assertOk()->assertSee('LT-9921');
        $this->actingAs(Usuario::where('correo', 'dr.carlos@norte.demo')->first())->get('/trazabilidad-lotes?lote=LT-9921')->assertDontSee('MarcaDemo');
    }

    public function test_sesion_estetica_exige_consentimiento_y_descuenta_el_lote(): void
    {
        $a = $this->atencion();
        [$servicio, $lote] = $this->en(function () {
            $p = Producto::create(['nombre' => 'Ácido hialurónico 1 ml', 'unidad_medida' => 'unidad', 'stock_minimo' => 0]);
            $l = app(MoverInventario::class)->ingresar($p, \App\Domain\Empresa\Modelos\Sede::first()->id, 'AH-001', now()->addYear()->toDateString(), 3, Usuario::where('correo', 'dra.ana@sonrisa.demo')->first());

            return [Servicio::first(), $l];
        });

        $this->dra()->post("/atenciones/{$a->uuid}/estetica", ['servicio' => $servicio->uuid, 'zona' => 'labios'])->assertSessionHasErrors('consentimiento');

        $plantilla = $this->en(fn () => PlantillaConsentimiento::where('tipo', 'informado')->first());
        $this->dra()->post("/atenciones/{$a->uuid}/consentimientos", ['plantilla' => $plantilla->uuid, 'medio' => 'manuscrito_digitalizado', 'documento' => UploadedFile::fake()->create('c.pdf', 50, 'application/pdf')]);
        $consentimiento = $this->en(fn () => \App\Domain\Consentimientos\Modelos\Consentimiento::first());

        $this->dra()->post("/atenciones/{$a->uuid}/estetica", ['servicio' => $servicio->uuid, 'consentimiento' => $consentimiento->uuid, 'zona' => 'labios',
            'insumos' => [['lote' => $lote->id, 'cantidad' => 5, 'unidad' => 'ml']]])->assertSessionHasErrors('insumos');
        $this->dra()->post("/atenciones/{$a->uuid}/estetica", ['servicio' => $servicio->uuid, 'consentimiento' => $consentimiento->uuid, 'zona' => 'labios',
            'insumos' => [['lote' => $lote->id, 'cantidad' => 1, 'unidad' => 'ml']]])->assertSessionHasNoErrors();

        $this->assertEquals(2, (float) $this->en(fn () => $lote->refresh()->cantidad_disponible));
        $this->assertSame(1, $this->en(fn () => SesionEstetica::count()));
        $this->dra()->get('/trazabilidad-lotes?lote=AH-001')->assertOk()->assertSee('Ácido hialurónico');
    }
}
