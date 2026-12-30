<?php

namespace Tests\Feature\Agenda;

use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Agenda\Modelos\Sillon;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AgendaTest extends TestCase
{
    use RefreshDatabase;

    private string $manana;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ClinicasDemoSeeder::class);
        app(ContextoEmpresa::class)->limpiar();
        $this->manana = now(config('agendadent.zona_horaria'))->addDays(2)->format('Y-m-d');
    }

    /** Ejecuta dentro de una clínica de demostración, por RUC. */
    private function en(string $ruc, callable $f): mixed
    {
        return app(ContextoEmpresa::class)->ejecutarComo(DB::table('empresa')->where('ruc', $ruc)->value('id'), $f);
    }

    private function datosCita(string $hora = '09:00', int $duracion = 30, int $sillon = 0): array
    {
        return $this->en('20999999901', fn () => [
            'paciente' => Paciente::orderBy('id')->first()->uuid,
            'profesional' => Profesional::first()->uuid,
            'sillon' => Sillon::orderBy('nombre')->get()[$sillon]->uuid,
            'fecha' => $this->manana,
            'hora' => $hora,
            'duracion' => $duracion,
            'motivo' => 'Control',
        ]);
    }

    public function test_recepcion_ve_la_agenda_del_dia_con_sala_de_espera(): void
    {
        $this->comoUsuario('recepcion@sonrisa.demo')->get('/agenda')
            ->assertOk()->assertSee('Sillón 1')->assertSee('Sala de espera')->assertSee('Valentina');
    }

    public function test_programa_una_cita_y_aparece_en_el_dia(): void
    {
        $this->comoUsuario('recepcion@sonrisa.demo')->post('/agenda/citas', $this->datosCita())
            ->assertRedirect('/agenda?fecha='.$this->manana);

        $this->get('/agenda?fecha='.$this->manana)->assertSee('09:00 · Quispe Huamán, María Elena');
        $cita = $this->en('20999999901', fn () => Cita::where('motivo', 'Control')->latest('id')->first());
        $this->assertSame('09:00', $cita->inicia_en->timezone('America/Lima')->format('H:i'));
        $this->assertSame('14:00', $cita->inicia_en->utc()->format('H:i'), 'Se guarda en UTC');
    }

    public function test_no_permite_dos_citas_cruzadas_en_el_mismo_sillon(): void
    {
        $this->comoUsuario('recepcion@sonrisa.demo')->post('/agenda/citas', $this->datosCita('09:00', 60));
        $this->post('/agenda/citas', $this->datosCita('09:30', 30))
            ->assertSessionHasErrors(['inicia_en' => 'El sillón ya tiene una cita en ese horario.']);
    }

    public function test_no_permite_que_el_profesional_este_en_dos_sillones_a_la_vez(): void
    {
        $this->comoUsuario('recepcion@sonrisa.demo')->post('/agenda/citas', $this->datosCita('09:00', 60, 0));
        $this->post('/agenda/citas', $this->datosCita('09:15', 30, 1))
            ->assertSessionHasErrors(['inicia_en' => 'El profesional ya tiene una cita en ese horario.']);
    }

    public function test_la_base_de_datos_rechaza_el_cruce_aunque_se_salte_la_aplicacion(): void
    {
        $this->en('20999999901', function () {
            $cita = Cita::where('estado', 'confirmada')->first();
            $this->assertRechazadoPorBaseDeDatos(fn () => Cita::create([
                'sede_id' => $cita->sede_id, 'sillon_id' => $cita->sillon_id,
                'profesional_id' => $cita->profesional_id, 'paciente_id' => $cita->paciente_id,
                'inicia_en' => $cita->inicia_en->copy()->addMinutes(10), 'termina_en' => $cita->termina_en,
            ]), 'cita_sillon_sin_cruce');
        });
    }

    public function test_una_cita_cancelada_libera_el_horario(): void
    {
        $this->comoUsuario('recepcion@sonrisa.demo')->post('/agenda/citas', $this->datosCita('10:00'));
        $cita = $this->en('20999999901', fn () => Cita::where('motivo', 'Control')->latest('id')->first());
        $this->post("/agenda/citas/{$cita->uuid}/estado", ['estado' => 'cancelada', 'motivo' => 'Viaje'])->assertSessionHasNoErrors();
        $this->post('/agenda/citas', $this->datosCita('10:00'))->assertSessionHasNoErrors();
    }

    public function test_flujo_de_llegada_y_paso_a_sillon_calcula_la_espera(): void
    {
        $this->comoUsuario('recepcion@sonrisa.demo')->post('/agenda/citas', $this->datosCita('11:00'));
        $cita = $this->en('20999999901', fn () => Cita::where('motivo', 'Control')->latest('id')->first());

        $this->post("/agenda/citas/{$cita->uuid}/estado", ['estado' => 'en_sala_espera']);
        $this->travel(12)->minutes();
        $this->post("/agenda/citas/{$cita->uuid}/estado", ['estado' => 'en_atencion']);

        $cita = $this->en('20999999901', fn () => $cita->fresh());
        $this->assertSame('en_atencion', $cita->estado);
        $this->assertSame(12, $cita->minutosDeEspera());
    }

    public function test_rechaza_una_transicion_de_estado_invalida(): void
    {
        $cita = $this->en('20999999901', fn () => Cita::where('estado', 'atendida')->first());
        $this->comoUsuario('recepcion@sonrisa.demo')
            ->post("/agenda/citas/{$cita->uuid}/estado", ['estado' => 'programada'])->assertStatus(409);
    }

    public function test_cancelar_exige_motivo(): void
    {
        $cita = $this->en('20999999901', fn () => Cita::where('estado', 'programada')->first());
        $this->comoUsuario('recepcion@sonrisa.demo')
            ->post("/agenda/citas/{$cita->uuid}/estado", ['estado' => 'cancelada'])->assertStatus(422);
    }

    public function test_reprograma_una_cita(): void
    {
        $cita = $this->en('20999999901', fn () => Cita::where('estado', 'programada')->first());
        $this->comoUsuario('recepcion@sonrisa.demo')
            ->put("/agenda/citas/{$cita->uuid}", ['fecha' => $this->manana] + $this->datosCita('17:00', 45))
            ->assertRedirect("/agenda/citas/{$cita->uuid}");
        $cita = $this->en('20999999901', fn () => $cita->fresh());
        $this->assertSame('17:00', $cita->inicia_en->timezone('America/Lima')->format('H:i'));
        $this->assertSame(45, (int) $cita->inicia_en->diffInMinutes($cita->termina_en));
    }

    public function test_mueve_una_cita_arrastrandola_y_conserva_su_duracion(): void
    {
        $cita = $this->en('20999999901', fn () => Cita::where('estado', 'programada')->first());
        $duracion = (int) $cita->inicia_en->diffInMinutes($cita->termina_en);
        $sillon2 = $this->en('20999999901', fn () => Sillon::orderBy('nombre')->get()[1]);

        $this->comoUsuario('recepcion@sonrisa.demo')
            ->patchJson("/agenda/citas/{$cita->uuid}/mover", ['sillon' => $sillon2->uuid, 'fecha' => $this->manana, 'hora' => '18:30'])
            ->assertOk()->assertJsonFragment(['mensaje' => 'Cita de '.$this->en('20999999901', fn () => $cita->paciente->nombreCompleto()).' movida a las 18:30 en '.$sillon2->nombre.'.']);

        $cita = $this->en('20999999901', fn () => $cita->fresh());
        $this->assertSame('18:30', $cita->inicia_en->timezone('America/Lima')->format('H:i'));
        $this->assertSame($sillon2->id, $cita->sillon_id);
        $this->assertSame($duracion, (int) $cita->inicia_en->diffInMinutes($cita->termina_en));
    }

    public function test_no_mueve_una_cita_encima_de_otra(): void
    {
        $this->comoUsuario('recepcion@sonrisa.demo')->post('/agenda/citas', $this->datosCita('10:00', 60))->assertSessionHasNoErrors();
        $cita = $this->en('20999999901', fn () => Cita::where('estado', 'programada')->where('inicia_en', '<', now()->addDay())->first());
        $sillon = $this->en('20999999901', fn () => Sillon::orderBy('nombre')->first());

        $this->patchJson("/agenda/citas/{$cita->uuid}/mover", ['sillon' => $sillon->uuid, 'fecha' => $this->manana, 'hora' => '10:30'])
            ->assertStatus(422)->assertJsonStructure(['mensaje']);
    }

    public function test_no_se_mueven_citas_de_otra_clinica(): void
    {
        $cita = $this->en('20999999902', fn () => Cita::first());
        $sillon = $this->en('20999999901', fn () => Sillon::first());
        $this->comoUsuario('recepcion@sonrisa.demo')
            ->patchJson("/agenda/citas/{$cita->uuid}/mover", ['sillon' => $sillon->uuid, 'fecha' => $this->manana, 'hora' => '09:00'])
            ->assertNotFound();
    }

    public function test_una_clinica_no_ve_ni_toca_citas_de_otra(): void
    {
        $cita = $this->en('20999999902', fn () => Cita::first());
        $this->comoUsuario('dra.ana@sonrisa.demo')->get("/agenda/citas/{$cita->uuid}")->assertNotFound();
        $this->post("/agenda/citas/{$cita->uuid}/estado", ['estado' => 'cancelada', 'motivo' => 'x'])->assertNotFound();
        $this->get('/agenda')->assertDontSee('Mendoza Rojas');
    }

    public function test_no_acepta_paciente_de_otra_clinica_al_programar(): void
    {
        $ajeno = $this->en('20999999902', fn () => Paciente::first()->uuid);
        $this->comoUsuario('recepcion@sonrisa.demo')
            ->post('/agenda/citas', ['paciente' => $ajeno] + $this->datosCita())
            ->assertSessionHasErrors('paciente');
    }

    public function test_la_atencion_registrada_desde_la_cita_queda_vinculada(): void
    {
        $cita = $this->en('20999999901', fn () => Cita::where('estado', 'en_atencion')->first());
        $paciente = $this->en('20999999901', fn () => $cita->paciente);

        $this->comoUsuario('dra.ana@sonrisa.demo')->get("/agenda/citas/{$cita->uuid}")->assertSee('Registrar atención');
        $this->post("/pacientes/{$paciente->uuid}/atenciones", [
            'cita' => $cita->uuid, 'tipo' => 'continuadora', 'motivo_consulta' => 'Control posoperatorio',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame($cita->id, DB::table('atencion')->where('motivo_consulta', 'Control posoperatorio')->value('cita_id'));
    }

    public function test_el_contador_no_ve_la_agenda(): void
    {
        $this->en('20999999901', function () {
            $u = new \App\Domain\Acceso\Modelos\Usuario(['nombre' => 'Conta', 'correo' => 'conta@sonrisa.demo', 'clave_hash' => 'x']);
            $u->empresa_id = app(ContextoEmpresa::class)->empresaId();
            $u->save();
            $u->roles()->attach(\App\Domain\Acceso\Modelos\Rol::where('codigo', 'contador')->value('id'));
        });
        $this->comoUsuario('conta@sonrisa.demo')->get('/agenda')->assertForbidden();
    }
}
