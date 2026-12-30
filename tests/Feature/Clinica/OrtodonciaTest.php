<?php

namespace Tests\Feature\Clinica;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Controles\Modelos\ControlProgramado;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\Imagenes\Modelos\RegistroImagen;
use App\Domain\Ortodoncia\Modelos\Aparatologia;
use App\Domain\Ortodoncia\Modelos\CasoOrtodoncia;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrtodonciaTest extends TestCase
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

    private function atencion(Paciente $p): Atencion
    {
        $this->dra()->post("/pacientes/{$p->uuid}/atenciones", ['tipo' => 'continuadora', 'motivo_consulta' => 'Control de ortodoncia'])->assertRedirect();

        return $this->en(fn () => Atencion::latest('id')->first());
    }

    public function test_ciclo_del_caso_controles_recementado_e_imagenes(): void
    {
        $p = $this->en(fn () => Paciente::orderBy('id')->skip(1)->first());
        $a = $this->atencion($p);
        $this->dra()->post("/pacientes/{$p->uuid}/ortodoncia", ['tipo_aparatologia' => 'brackets_metalicos', 'inicio_el' => now()->toDateString(), 'duracion_estimada_meses' => 18, 'fases' => ['alineacion', 'nivelacion']])->assertRedirect();
        $caso = $this->en(fn () => CasoOrtodoncia::first());
        $this->assertSame(2, $this->en(fn () => $caso->fases()->count()));
        $this->dra()->post("/pacientes/{$p->uuid}/ortodoncia", ['tipo_aparatologia' => 'alineadores', 'inicio_el' => now()->toDateString(), 'duracion_estimada_meses' => 12])->assertStatus(409);

        $proximo = now()->addWeeks(5)->toDateString();
        $this->dra()->post("/atenciones/{$a->uuid}/ortodoncia/control", ['arco_superior' => '0.014 NiTi', 'adherencia_paciente' => 'buena', 'proximo_control_el' => $proximo])->assertSessionHasNoErrors();
        $this->dra()->post("/atenciones/{$a->uuid}/ortodoncia/aparatos", ['dispositivo' => 'bracket', 'piezas' => '11, 12, 21'])->assertSessionHasNoErrors();
        $this->dra()->post("/atenciones/{$a->uuid}/imagenes", ['imagen' => UploadedFile::fake()->image('frontal.jpg'), 'tipo' => 'intraoral_frontal', 'etapa' => 'inicial'])->assertSessionHasNoErrors();
        $this->dra()->post("/atenciones/{$a->uuid}/firmar")->assertRedirect();
        $this->assertSame('activo', $this->en(fn () => $caso->refresh()->estado));

        // El siguiente control programado usa la fecha que fijó el ortodoncista.
        $this->assertSame($proximo, $this->en(fn () => ControlProgramado::where('atencion_origen_id', $a->id)->first()->vence_el->toDateString()));

        // Recementado en la siguiente atención: la fila vieja se cierra, nace otra.
        $b = $this->atencion($p);
        $bracket = $this->en(fn () => Aparatologia::where('pieza_fdi', 11)->first());
        $this->en(fn () => $this->assertRechazadoPorBaseDeDatos(fn () => $bracket->update(['marca' => 'Otra'])));
        $this->dra()->post("/atenciones/{$b->uuid}/ortodoncia/aparatos/{$bracket->id}/retirar", ['motivo_retiro' => 'descementado', 'recementar' => 1])->assertSessionHasNoErrors();
        $this->assertSame(2, $this->en(fn () => Aparatologia::where('pieza_fdi', 11)->count()));
        $this->assertSame(1, $this->en(fn () => Aparatologia::where('pieza_fdi', 11)->whereNull('retirado_en')->count()));

        // Extensión con registro; el fin no cambia por otra vía.
        $this->en(fn () => $this->assertRechazadoPorBaseDeDatos(fn () => $caso->refresh()->update(['fin_estimado_el' => now()->addYears(3)->toDateString()])));
        $this->dra()->post("/ortodoncia/{$caso->uuid}/extender", ['meses' => 3, 'motivo' => 'Baja adherencia con elásticos'])->assertSessionHasNoErrors();
        $this->assertSame(21, $this->en(fn () => $caso->refresh()->duracion_estimada_meses));

        $this->dra()->get("/ortodoncia/{$caso->uuid}")->assertOk()->assertSee('Recementados')->assertSee('Baja adherencia');
        $this->dra()->get('/ortodoncia')->assertOk();
        $img = $this->en(fn () => RegistroImagen::first());
        $this->dra()->get("/imagenes/{$img->uuid}")->assertOk();
        $this->actingAs(Usuario::where('correo', 'dr.carlos@norte.demo')->first())->get("/imagenes/{$img->uuid}")->assertNotFound();
        $this->actingAs(Usuario::where('correo', 'recepcion@sonrisa.demo')->first())->get("/imagenes/{$img->uuid}")->assertForbidden();

        $this->dra()->post("/ortodoncia/{$caso->uuid}/estado", ['estado' => 'abandonado'])->assertSessionHasErrors('motivo_cierre');
    }
}
