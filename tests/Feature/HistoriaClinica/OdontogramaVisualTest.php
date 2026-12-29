<?php

namespace Tests\Feature\HistoriaClinica;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\Odontograma\Modelos\Odontograma;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OdontogramaVisualTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ClinicasDemoSeeder::class);
        app(ContextoEmpresa::class)->limpiar();
    }

    private function sonrisa(callable $f): mixed
    {
        return app(ContextoEmpresa::class)->ejecutarComo(DB::table('empresa')->where('ruc', '20999999901')->value('id'), $f);
    }

    private function doctora(): Usuario
    {
        return Usuario::where('correo', 'dra.ana@sonrisa.demo')->first();
    }

    private function nuevaAtencion(): Atencion
    {
        $firmada = $this->sonrisa(fn () => Atencion::whereNotNull('firmada_en')->first());
        $paciente = $this->sonrisa(fn () => $firmada->historiaClinica->paciente);
        $this->actingAs($this->doctora())->post(route('atenciones.store', $paciente), ['tipo' => 'continuadora', 'motivo_consulta' => 'Control'])->assertRedirect();

        return $this->sonrisa(fn () => Atencion::whereNull('firmada_en')->latest('id')->first());
    }

    private function catalogo(string $nombre): int
    {
        return DB::table('catalogo_hallazgo')->where('nombre', $nombre)->value('id');
    }

    public function test_la_demo_trae_un_odontograma_inicial_firmado_con_la_atencion(): void
    {
        $o = $this->sonrisa(fn () => Odontograma::where('tipo', 'inicial')->first());
        $this->assertNotNull($o->firmado_en);
        $this->assertSame(64, strlen($o->hash_contenido));
        $this->assertGreaterThan(0, $this->sonrisa(fn () => $o->hallazgos()->count()));

        $atencion = $this->sonrisa(fn () => Atencion::find($o->atencion_id));
        $this->actingAs($this->doctora())->get(route('odontogramas.show', $atencion))
            ->assertOk()->assertSee('Odontograma inicial')->assertSee('carta-dental', false)->assertSee('Firmado');
    }

    public function test_una_evolucion_parte_de_la_ultima_version_y_muestra_los_cambios(): void
    {
        $atencion = $this->nuevaAtencion();
        $this->post(route('odontogramas.iniciar', $atencion), ['dentadura' => 'permanente'])->assertRedirect(route('odontogramas.show', $atencion));

        $evo = $this->sonrisa(fn () => Odontograma::where('atencion_id', $atencion->id)->first());
        $inicial = $this->sonrisa(fn () => Odontograma::where('tipo', 'inicial')->first());
        $this->assertSame('evolucion', $evo->tipo);
        $this->assertSame($inicial->id, $evo->odontograma_previo_id);
        $this->assertSame($this->sonrisa(fn () => $inicial->hallazgos()->count()), $this->sonrisa(fn () => $evo->hallazgos()->count()));

        $this->post(route('odontogramas.agregar', $atencion), [
            'pieza_fdi' => 11, 'superficie' => 'vestibular', 'catalogo_hallazgo_id' => $this->catalogo('Caries'),
        ])->assertSessionHasNoErrors();
        $this->get(route('odontogramas.show', $atencion))->assertSee('+ Caries')->assertSee('Pieza 11 · Vestibular');

        // La inicial no cambió.
        $this->assertFalse(DB::table('hallazgo')->where('odontograma_id', $inicial->id)->where('pieza_fdi', 11)->exists());
    }

    public function test_valida_pieza_fdi_y_superficie(): void
    {
        $atencion = $this->nuevaAtencion();
        $this->post(route('odontogramas.iniciar', $atencion), ['dentadura' => 'permanente']);

        $this->post(route('odontogramas.agregar', $atencion), ['pieza_fdi' => 19, 'superficie' => 'mesial', 'catalogo_hallazgo_id' => $this->catalogo('Caries')])
            ->assertSessionHasErrors('pieza_fdi');
        $this->post(route('odontogramas.agregar', $atencion), ['pieza_fdi' => 11, 'catalogo_hallazgo_id' => $this->catalogo('Caries')])
            ->assertSessionHasErrors('superficie');
        // Un hallazgo de toda la pieza ignora la superficie.
        $this->post(route('odontogramas.agregar', $atencion), ['pieza_fdi' => 11, 'superficie' => 'mesial', 'catalogo_hallazgo_id' => $this->catalogo('Corona')])
            ->assertSessionHasNoErrors();
        $this->assertNull(DB::table('hallazgo')->where('pieza_fdi', 11)->where('catalogo_hallazgo_id', $this->catalogo('Corona'))->value('superficie'));
    }

    public function test_al_firmar_la_atencion_se_firma_su_odontograma_y_ya_no_cambia(): void
    {
        $atencion = $this->nuevaAtencion();
        $this->post(route('odontogramas.iniciar', $atencion), ['dentadura' => 'mixta']);
        $this->post(route('atenciones.firmar', $atencion))->assertRedirect();

        $evo = $this->sonrisa(fn () => Odontograma::where('atencion_id', $atencion->id)->first());
        $this->assertNotNull($evo->firmado_en);
        $this->post(route('odontogramas.agregar', $atencion), ['pieza_fdi' => 11, 'superficie' => 'mesial', 'catalogo_hallazgo_id' => $this->catalogo('Caries')])
            ->assertStatus(409);
    }

    public function test_recepcion_no_ve_el_odontograma_y_otra_clinica_no_lo_encuentra(): void
    {
        $o = $this->sonrisa(fn () => Odontograma::first());
        $atencion = $this->sonrisa(fn () => Atencion::find($o->atencion_id));

        $this->actingAs(Usuario::where('correo', 'recepcion@sonrisa.demo')->first())->get(route('odontogramas.show', $atencion))->assertForbidden();
        $this->actingAs(Usuario::where('correo', 'dr.carlos@norte.demo')->first())->get(route('odontogramas.show', $atencion))->assertNotFound();
    }
}
