<?php

namespace Tests\Feature\Agenda;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Agenda\Modelos\ListaEspera;
use App\Domain\Agenda\Modelos\Sillon;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ListaEsperaTest extends TestCase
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

    public function test_al_cancelarse_una_cita_la_agenda_propone_candidatos_y_agendar_cierra_la_espera(): void
    {
        $fecha = now(config('agendadent.zona_horaria'))->addDays(3)->format('Y-m-d');
        [$p1, $p2] = $this->en(fn () => Paciente::orderBy('id')->take(2)->get()->all());
        $prof = $this->en(fn () => Profesional::first());
        $sillon = $this->en(fn () => Sillon::orderBy('nombre')->first());
        $this->actingAs(Usuario::where('correo', 'recepcion@sonrisa.demo')->first());

        $this->post('/lista-espera', ['paciente' => $p2->uuid, 'prioridad' => 'alta', 'turno' => 'manana', 'disponible_desde' => now(config('agendadent.zona_horaria'))->toDateString()])->assertSessionHasNoErrors();
        $this->post('/lista-espera', ['paciente' => $p2->uuid, 'prioridad' => 'normal', 'turno' => 'cualquiera', 'disponible_desde' => now(config('agendadent.zona_horaria'))->toDateString()])->assertSessionHasErrors('paciente');
        $this->get('/lista-espera')->assertOk()->assertSee($p2->nombreCompleto());

        $this->post('/agenda/citas', ['paciente' => $p1->uuid, 'profesional' => $prof->uuid, 'sillon' => $sillon->uuid, 'fecha' => $fecha, 'hora' => '10:00', 'duracion' => 30, 'motivo' => 'Control'])->assertSessionHasNoErrors();
        $cita = $this->en(fn () => Cita::latest('id')->first());
        $this->post("/agenda/citas/{$cita->uuid}/estado", ['estado' => 'cancelada', 'motivo' => 'Viaje'])->assertSessionHasNoErrors();

        $this->get('/agenda?fecha='.$fecha)->assertOk()->assertSee('Se liberó 10:00')->assertSee('Agendar aquí');

        // Una tarde no le sirve a quien pidió mañana.
        $entrada = $this->en(fn () => ListaEspera::first());
        $this->assertFalse($entrada->calzaCon(\Carbon\Carbon::parse($fecha.' 16:00', 'America/Lima'), null));

        $this->post('/agenda/citas', ['paciente' => $p2->uuid, 'profesional' => $prof->uuid, 'sillon' => $sillon->uuid, 'fecha' => $fecha, 'hora' => '10:00', 'duracion' => 30, 'motivo' => 'Control'])->assertSessionHasNoErrors();
        $entrada = $this->en(fn () => $entrada->fresh());
        $this->assertSame('agendada', $entrada->estado);
        $this->assertNotNull($entrada->cita_id);
        $this->assertRechazadoPorBaseDeDatos(fn () => $this->en(fn () => DB::table('lista_espera')->where('id', $entrada->id)->update(['cita_id' => null])));
    }
}
