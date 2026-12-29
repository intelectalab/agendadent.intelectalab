<?php

namespace Tests\Feature\HistoriaClinica;

use App\Domain\Consentimientos\Modelos\Consentimiento;
use App\Domain\Consentimientos\Modelos\PlantillaConsentimiento;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\Recetas\Modelos\Receta;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ConsentimientosYRecetasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(ClinicasDemoSeeder::class);
        app(ContextoEmpresa::class)->limpiar();
    }

    private function sonrisa(callable $f): mixed
    {
        return app(ContextoEmpresa::class)->ejecutarComo(DB::table('empresa')->where('ruc', '20999999901')->value('id'), $f);
    }

    private function atencion(): Atencion
    {
        return $this->sonrisa(fn () => Atencion::whereNotNull('firmada_en')->first());
    }

    public function test_imprime_el_consentimiento_con_los_datos_del_paciente(): void
    {
        $atencion = $this->atencion();
        $plantilla = $this->sonrisa(fn () => PlantillaConsentimiento::where('tipo', 'informado')->first());
        $this->comoUsuario('dra.ana@sonrisa.demo')->get("/atenciones/{$atencion->uuid}/consentimientos/{$plantilla->uuid}/imprimir?procedimiento=Endodoncia")
            ->assertOk()->assertSee('Quispe Huamán, María Elena')->assertSee('DNI 70000001')->assertSee('Endodoncia')->assertSee('Huella');
    }

    public function test_registra_el_consentimiento_digitalizado_con_su_huella_y_no_se_puede_cambiar(): void
    {
        $atencion = $this->atencion();
        $plantilla = $this->sonrisa(fn () => PlantillaConsentimiento::where('tipo', 'informado')->first());
        $archivo = UploadedFile::fake()->create('consentimiento.pdf', 120, 'application/pdf');

        $this->comoUsuario('dra.ana@sonrisa.demo')->post("/atenciones/{$atencion->uuid}/consentimientos", [
            'plantilla' => $plantilla->uuid, 'medio' => 'manuscrito_digitalizado', 'documento' => $archivo,
        ])->assertRedirect("/atenciones/{$atencion->uuid}");

        $this->sonrisa(function () use ($plantilla) {
            $c = Consentimiento::first();
            $this->assertSame('v1', $c->texto_version);
            $this->assertSame(64, strlen($c->documento_hash));
            Storage::disk('local')->assertExists($c->documento_ruta);
            $this->assertRechazadoPorBaseDeDatos(fn () => $c->update(['medio' => 'biometrico_presencial']), 'append-only');
        });
        $this->get('/consentimientos/'.$this->sonrisa(fn () => Consentimiento::first()->uuid).'/documento')->assertOk();
        $this->assertTrue(DB::table('auditoria_acceso')->where('accion', 'ver_consentimiento')->exists());
    }

    public function test_la_base_rechaza_la_firma_electronica_del_paciente(): void
    {
        $this->sonrisa(function () {
            $atencion = Atencion::first();
            $plantilla = PlantillaConsentimiento::first();
            $this->assertRechazadoPorBaseDeDatos(fn () => Consentimiento::create([
                'atencion_id' => $atencion->id, 'plantilla_id' => $plantilla->id, 'tipo' => 'informado', 'texto_version' => 'v1',
                'medio' => 'firma_electronica_paciente', 'documento_ruta' => 'x', 'documento_nombre' => 'x', 'documento_hash' => str_repeat('a', 64),
                'registrado_por_id' => DB::table('usuario')->where('correo', 'dra.ana@sonrisa.demo')->value('id'),
            ]), 'consentimiento_medio_valido');
        });
    }

    public function test_recepcion_no_registra_consentimientos_ni_ve_recetas(): void
    {
        $atencion = $this->atencion();
        $receta = $this->sonrisa(fn () => Receta::first());
        $this->comoUsuario('recepcion@sonrisa.demo')->post("/atenciones/{$atencion->uuid}/consentimientos", [])->assertForbidden();
        $this->get("/recetas/{$receta->uuid}")->assertForbidden();
    }

    public function test_editar_un_texto_publica_una_version_nueva_sin_tocar_la_anterior(): void
    {
        $this->comoUsuario('dra.ana@sonrisa.demo')->post('/plantillas-consentimiento', [
            'tipo' => 'informado', 'titulo' => 'Consentimiento informado para tratamiento odontológico', 'texto' => 'Texto nuevo para {paciente}.',
        ])->assertRedirect('/plantillas-consentimiento');

        $this->sonrisa(function () {
            $versiones = PlantillaConsentimiento::where('tipo', 'informado')->orderBy('id')->get();
            $this->assertSame(['v1', 'v2'], $versiones->pluck('version')->all());
            $this->assertSame([false, true], $versiones->pluck('activa')->all());
            $this->assertRechazadoPorBaseDeDatos(fn () => $versiones[0]->update(['texto' => 'cambiado']), 'versión nueva');
        });
    }

    public function test_receta_borrador_editable_y_firmada_inmutable(): void
    {
        $atencion = $this->atencion();
        $this->comoUsuario('dra.ana@sonrisa.demo')->post("/atenciones/{$atencion->uuid}/recetas", [
            'items' => [['denominacion' => 'Amoxicilina 500 mg cápsulas', 'dosis' => '1 cápsula', 'frecuencia' => 'Cada 8 horas', 'duracion' => '7 días']],
        ])->assertRedirect();
        $receta = $this->sonrisa(fn () => Receta::latest('id')->first());
        $this->assertFalse($receta->estaFirmada());

        $this->put("/recetas/{$receta->uuid}", ['items' => [['denominacion' => 'Amoxicilina 500 mg cápsulas', 'dosis' => '1 cápsula', 'frecuencia' => 'Cada 12 horas', 'duracion' => '7 días']]])->assertRedirect();
        $this->post("/recetas/{$receta->uuid}/firmar")->assertRedirect();
        $this->get("/recetas/{$receta->uuid}")->assertOk()->assertSee('Cada 12 horas')->assertSee('Rp.');

        $this->put("/recetas/{$receta->uuid}", ['items' => [['denominacion' => 'Otra', 'dosis' => '1', 'frecuencia' => '1', 'duracion' => '1']]])->assertStatus(409);
        $this->sonrisa(function () use ($receta) {
            $receta = $receta->fresh('items');
            $this->assertSame(64, strlen($receta->hash_contenido));
            $this->assertRechazadoPorBaseDeDatos(fn () => $receta->update(['indicaciones_generales' => 'x']), 'firmado');
            $this->assertRechazadoPorBaseDeDatos(fn () => $receta->items->first()->update(['dosis' => '2']), 'firmado');
        });
    }

    public function test_receta_valida_campos_obligatorios(): void
    {
        $atencion = $this->atencion();
        $this->comoUsuario('dra.ana@sonrisa.demo')->post("/atenciones/{$atencion->uuid}/recetas", [
            'items' => [['denominacion' => 'Paracetamol', 'dosis' => '', 'frecuencia' => '', 'duracion' => '']],
        ])->assertSessionHasErrors(['items.0.dosis', 'items.0.frecuencia', 'items.0.duracion']);
    }

    public function test_recetas_y_consentimientos_aislados_entre_clinicas(): void
    {
        $receta = $this->sonrisa(fn () => Receta::first());
        $this->comoUsuario('dr.carlos@norte.demo')->get("/recetas/{$receta->uuid}")->assertNotFound();
    }
}
