<?php

namespace Tests\Feature\Clinica;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Endodoncia\Modelos\Conducto;
use App\Domain\Endodoncia\Modelos\TratamientoEndodoncia;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EndodonciaTest extends TestCase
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

    public function test_ficha_completa_exige_referencia_y_pieza_de_control_distinta(): void
    {
        $paciente = $this->en(fn () => Paciente::orderBy('id')->skip(1)->first());
        $this->dra()->post("/pacientes/{$paciente->uuid}/atenciones", ['tipo' => 'continuadora', 'motivo_consulta' => 'Dolor espontáneo'])->assertRedirect();
        $a = $this->en(fn () => Atencion::latest('id')->first());

        $this->dra()->post("/atenciones/{$a->uuid}/endodoncia/pruebas", ['pieza_fdi' => 36, 'tipo' => 'frio', 'resultado' => 'exagerada', 'pieza_control_fdi' => 36])->assertSessionHasErrors('pieza_control_fdi');
        $this->dra()->post("/atenciones/{$a->uuid}/endodoncia/pruebas", ['pieza_fdi' => 36, 'tipo' => 'frio', 'resultado' => 'exagerada', 'pieza_control_fdi' => 46])->assertSessionHasNoErrors();

        $base = ['pieza_fdi' => 36, 'sesiones' => 2, 'diagnostico_pulpar' => 'pulpitis_irreversible_sintomatica', 'diagnostico_periapical' => 'periodontitis_apical_sintomatica'];
        $this->dra()->post("/atenciones/{$a->uuid}/endodoncia/tratamientos", $base + ['conductos' => [['nombre' => 'MV', 'longitud' => '21', 'referencia' => '']]])
            ->assertSessionHasErrors('conductos.0.referencia');
        $this->dra()->post("/atenciones/{$a->uuid}/endodoncia/tratamientos", $base + ['conductos' => [
            ['nombre' => 'MV', 'longitud' => '21', 'referencia' => 'Cúspide MV', 'lima' => 'K 25'],
            ['nombre' => 'D', 'longitud' => '22.5', 'referencia' => 'Cúspide DV', 'obturado' => 1],
        ]])->assertSessionHasNoErrors();
        $this->dra()->get("/atenciones/{$a->uuid}/endodoncia")->assertOk()->assertSee('Pulpitis irreversible sintomática')->assertSee('22.5 mm');

        $this->dra()->post("/atenciones/{$a->uuid}/firmar");
        $this->en(fn () => $this->assertRechazadoPorBaseDeDatos(fn () => Conducto::first()->update(['longitud_trabajo_mm' => 19])));
        $this->dra()->post("/atenciones/{$a->uuid}/endodoncia/pruebas", ['pieza_fdi' => 11, 'tipo' => 'frio', 'resultado' => 'normal'])->assertStatus(409);
        $this->assertSame(1, $this->en(fn () => TratamientoEndodoncia::count()));
    }
}
