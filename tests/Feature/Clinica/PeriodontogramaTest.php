<?php

namespace Tests\Feature\Clinica;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Domain\Periodoncia\Modelos\Periodontograma;
use App\Domain\Periodoncia\Modelos\PeriodontogramaMedicion;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PeriodontogramaTest extends TestCase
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

    private function dra(): static
    {
        return $this->actingAs(Usuario::where('correo', 'dra.ana@sonrisa.demo')->first());
    }

    private function atencion(): Atencion
    {
        $paciente = $this->en(fn () => Paciente::orderBy('id')->skip(1)->first());
        $this->dra()->post("/pacientes/{$paciente->uuid}/atenciones", ['tipo' => 'continuadora', 'motivo_consulta' => 'Evaluación periodontal'])->assertRedirect();

        return $this->en(fn () => Atencion::latest('id')->first());
    }

    public function test_registra_medidas_calcula_indices_y_queda_fijo_al_firmar(): void
    {
        $a = $this->atencion();
        $this->dra()->post("/atenciones/{$a->uuid}/periodontograma")->assertRedirect();
        $this->dra()->put("/atenciones/{$a->uuid}/periodontograma", [
            'ps' => [16 => ['mv' => 3, 'v' => 6, 'dv' => 4], 11 => ['v' => 2]],
            'rec' => [16 => ['v' => 1]],
            'bop' => [16 => ['v' => 1]],
            'ausente' => [18 => 1],
            'mov' => [16 => 1],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $perio = $this->en(fn () => Periodontograma::with('piezas', 'mediciones')->where('atencion_id', $a->id)->first());
        $i = $perio->indices();
        $this->assertSame(4, $i['sitios']);
        $this->assertSame(1, $i['bolsas_6']);
        $this->assertSame(2, $i['bolsas_4']);
        $this->assertSame(25.0, (float) $i['sangrado']);
        $this->assertSame(1, $i['ausentes']);
        $this->dra()->get("/atenciones/{$a->uuid}/periodontograma")->assertOk()->assertSee('Bolsas');

        $this->dra()->put("/atenciones/{$a->uuid}/periodontograma", ['ps' => [16 => ['v' => 20]]])->assertSessionHasErrors();

        $this->dra()->post("/atenciones/{$a->uuid}/firmar")->assertRedirect();
        $this->dra()->put("/atenciones/{$a->uuid}/periodontograma", ['ps' => [16 => ['v' => 2]]])->assertStatus(409);
        $this->en(fn () => $this->assertRechazadoPorBaseDeDatos(fn () => PeriodontogramaMedicion::where('periodontograma_id', $perio->id)->update(['profundidad_sondaje' => 1])));

        // La siguiente atención parte de las medidas anteriores.
        $b = $this->atencion();
        $this->dra()->post("/atenciones/{$b->uuid}/periodontograma")->assertRedirect();
        $this->assertSame(4, $this->en(fn () => Periodontograma::where('atencion_id', $b->id)->first()->mediciones()->count()));
    }

    public function test_recepcion_no_lo_ve_y_otro_profesional_no_lo_edita(): void
    {
        $a = $this->atencion();
        $this->actingAs(Usuario::where('correo', 'recepcion@sonrisa.demo')->first())->get("/atenciones/{$a->uuid}/periodontograma")->assertForbidden();
        $this->actingAs(Usuario::where('correo', 'dr.luis@sonrisa.demo')->first())->post("/atenciones/{$a->uuid}/periodontograma")->assertForbidden();
    }
}
