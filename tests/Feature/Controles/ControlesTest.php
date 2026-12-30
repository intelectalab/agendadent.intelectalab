<?php

namespace Tests\Feature\Controles;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Catalogos\Modelos\Servicio;
use App\Domain\Controles\Modelos\ControlProgramado;
use App\Domain\Controles\Modelos\PreferenciaContacto;
use App\Domain\Controles\Modelos\ReglaControl;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ControlesTest extends TestCase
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

    /** Crea y firma una atención por la interfaz, con el procedimiento principal dado. */
    private function atencionFirmada(Paciente $paciente, ?Servicio $servicio): Atencion
    {
        $this->como('dra.ana@sonrisa.demo')->post("/pacientes/{$paciente->uuid}/atenciones", [
            'tipo' => 'continuadora', 'motivo_consulta' => 'Control', 'servicio' => $servicio?->uuid,
        ])->assertRedirect();
        $atencion = $this->en(fn () => Atencion::latest('id')->first());
        $this->como('dra.ana@sonrisa.demo')->post("/atenciones/{$atencion->uuid}/firmar")->assertRedirect();

        return $atencion->refresh();
    }

    public function test_el_control_nace_al_firmar_segun_la_regla_del_servicio(): void
    {
        [$paciente, $endo] = $this->en(fn () => [Paciente::orderBy('id')->skip(1)->first(), Servicio::where('codigo', 'END-01')->first()]);
        $this->en(fn () => ReglaControl::create(['servicio_id' => $endo->id, 'meses_hasta_control' => 3]));

        $atencion = $this->atencionFirmada($paciente, $endo);
        $control = $this->en(fn () => ControlProgramado::where('atencion_origen_id', $atencion->id)->first());
        $this->assertNotNull($control);
        $this->assertSame('programado', $control->estado);
        $this->assertSame($atencion->firmada_en->timezone('America/Lima')->addMonthsNoOverflow(3)->toDateString(), $control->vence_el->toDateString());

        // Sin procedimiento: regla general (6 meses). Y la nueva atención reemplaza al control anterior.
        $otra = $this->atencionFirmada($paciente, null);
        $nuevo = $this->en(fn () => ControlProgramado::where('atencion_origen_id', $otra->id)->first());
        $this->assertSame($otra->firmada_en->timezone('America/Lima')->addMonthsNoOverflow(6)->toDateString(), $nuevo->vence_el->toDateString());
        $this->assertSame('descartado', $this->en(fn () => $control->refresh()->estado));
    }

    public function test_no_existe_control_sin_atencion_firmada_ni_se_borra(): void
    {
        $this->en(function () {
            $borrador = Atencion::whereNull('firmada_en')->first() ?? app(\App\Domain\HistoriaClinica\Acciones\GuardarAtencion::class)->crear(
                Paciente::first()->historiaClinica, \App\Domain\HistoriaClinica\Modelos\Profesional::first(), ['tipo' => 'continuadora', 'motivo_consulta' => 'x']);
            $this->assertRechazadoPorBaseDeDatos(fn () => ControlProgramado::create([
                'sede_id' => $borrador->sede_id, 'paciente_id' => Paciente::first()->id, 'regla_control_id' => ReglaControl::general()->id,
                'atencion_origen_id' => $borrador->id, 'profesional_id' => $borrador->profesional_id, 'vence_el' => now()->addMonth(),
            ]), 'CONTROL_REQUIERE_ATENCION');
            $this->assertRechazadoPorBaseDeDatos(fn () => ControlProgramado::first()->delete());
        });
    }

    public function test_recepcion_avisa_por_whatsapp_y_al_agendar_se_cierra(): void
    {
        $control = $this->en(fn () => ControlProgramado::with('paciente')->where('estado', 'programado')->first());
        $r = $this->como('recepcion@sonrisa.demo')->post("/controles/{$control->uuid}/avisar", ['canal' => 'whatsapp']);
        $this->assertStringStartsWith('https://wa.me/51', $r->headers->get('Location'));
        $this->assertStringNotContainsString('Dolor', urldecode($r->headers->get('Location')));  // nada clínico en el mensaje
        $this->assertSame('avisado', $this->en(fn () => $control->refresh()->estado));

        $this->como('recepcion@sonrisa.demo')->get('/controles')->assertOk()->assertSee('Avisado');
        $sillon = $this->en(fn () => \App\Domain\Agenda\Modelos\Sillon::first());
        $this->como('recepcion@sonrisa.demo')->post('/agenda/citas', [
            'paciente' => $control->paciente->uuid, 'sillon' => $sillon->uuid,
            'profesional' => $this->en(fn () => \App\Domain\HistoriaClinica\Modelos\Profesional::first()->uuid),
            'fecha' => now('America/Lima')->addDays(9)->format('Y-m-d'), 'hora' => '12:00', 'duracion' => 30, 'motivo' => 'Control',
        ])->assertRedirect();
        $control = $this->en(fn () => $control->refresh());
        $this->assertSame('agendado', $control->estado);
        $this->assertNotNull($control->cita_id);
    }

    public function test_descartar_exige_motivo_y_respeta_la_preferencia_de_contacto(): void
    {
        $control = $this->en(fn () => ControlProgramado::where('estado', 'programado')->first());
        $this->como('recepcion@sonrisa.demo')->post("/controles/{$control->uuid}/descartar", ['motivo' => ''])->assertSessionHasErrors('motivo');
        $this->como('recepcion@sonrisa.demo')->post("/controles/{$control->uuid}/descartar", ['motivo' => 'Se mudó de ciudad', 'no_desea' => 1])->assertRedirect();
        $this->assertSame('descartado', $this->en(fn () => $control->refresh()->estado));
        $this->assertFalse($this->en(fn () => PreferenciaContacto::aceptaRecordatorios($control->paciente_id)));
        $this->en(fn () => $this->assertRechazadoPorBaseDeDatos(fn () => ControlProgramado::whereKey($control->id)->update(['estado' => 'programado'])));
    }

    public function test_permisos_y_reglas(): void
    {
        $this->como('dr.luis@sonrisa.demo')->get('/controles')->assertForbidden();
        $this->como('recepcion@sonrisa.demo')->post('/controles/reglas', ['general_meses' => 4, 'dias_antelacion' => 10])->assertForbidden();
        $pro = $this->en(fn () => Servicio::where('codigo', 'PRO-01')->first());
        $this->como('admin@sonrisa.demo')->post('/controles/reglas', ['general_meses' => 4, 'dias_antelacion' => 10, 'meses' => [$pro->uuid => 9]])->assertRedirect();
        $this->en(function () use ($pro) {
            $this->assertSame(4, ReglaControl::general()->meses_hasta_control);
            $this->assertSame(9, ReglaControl::para($pro->id)->meses_hasta_control);
        });
        $this->como('dr.carlos@norte.demo')->get('/controles')->assertOk()->assertDontSee('Quispe Huamán');
    }
}
