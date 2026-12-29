<?php

namespace Tests\Feature\HistoriaClinica;

use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('inmutabilidad')]
class FlujoAtencionTest extends TestCase
{
    use RefreshDatabase;

    private Paciente $paciente;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ClinicasDemoSeeder::class);
        $sonrisa = DB::table('empresa')->where('ruc', '20999999901')->value('id');
        app(ContextoEmpresa::class)->fijar($sonrisa);
        $this->paciente = Paciente::where('numero_documento', '70000002')->firstOrFail();
    }

    private function datos(array $cambios = []): array
    {
        return array_merge([
            'tipo' => 'continuadora',
            'motivo_consulta' => 'Control de restauración',
            'anamnesis' => 'Sin cambios',
            'examen' => 'Restauración en buen estado',
            'plan_terapeutico' => 'Control en seis meses',
        ], $cambios);
    }

    private function crearBorrador(): Atencion
    {
        $this->comoUsuario('dra.ana@sonrisa.demo')
            ->post("/pacientes/{$this->paciente->uuid}/atenciones", $this->datos())
            ->assertRedirect();

        return Atencion::latest('id')->firstOrFail();
    }

    public function test_el_odontologo_registra_edita_y_firma_una_atencion(): void
    {
        $atencion = $this->crearBorrador();
        $this->assertFalse($atencion->estaFirmada());

        $this->comoUsuario('dra.ana@sonrisa.demo')
            ->put("/atenciones/{$atencion->uuid}", $this->datos(['plan_terapeutico' => 'Control en tres meses']))
            ->assertRedirect();
        $this->comoUsuario('dra.ana@sonrisa.demo')->post("/atenciones/{$atencion->uuid}/firmar")->assertRedirect();

        $atencion->refresh();
        $this->assertTrue($atencion->estaFirmada());
        $this->assertSame('Control en tres meses', $atencion->plan_terapeutico);
        $this->assertSame(64, strlen($atencion->hash_contenido));
        $this->assertNotNull($this->paciente->historiaClinica->fresh()->ultima_atencion_en);
    }

    public function test_una_atencion_firmada_no_se_edita_desde_la_pantalla(): void
    {
        $atencion = $this->crearBorrador();
        $this->comoUsuario('dra.ana@sonrisa.demo')->post("/atenciones/{$atencion->uuid}/firmar");

        $this->comoUsuario('dra.ana@sonrisa.demo')->get("/atenciones/{$atencion->uuid}/editar")->assertStatus(409);
        $this->comoUsuario('dra.ana@sonrisa.demo')->put("/atenciones/{$atencion->uuid}", $this->datos(['motivo_consulta' => 'alterado']))->assertStatus(409);
        $this->comoUsuario('dra.ana@sonrisa.demo')->post("/atenciones/{$atencion->uuid}/firmar")->assertStatus(409);

        $this->assertSame('Control de restauración', $atencion->fresh()->motivo_consulta);
    }

    public function test_corregir_crea_una_atencion_nueva_enlazada_y_conserva_la_original(): void
    {
        $original = $this->crearBorrador();
        $this->comoUsuario('dra.ana@sonrisa.demo')->post("/atenciones/{$original->uuid}/firmar");

        $this->comoUsuario('dra.ana@sonrisa.demo')->post("/atenciones/{$original->uuid}/corregir")->assertRedirect();

        $correccion = Atencion::where('corrige_atencion_id', $original->id)->firstOrFail();
        $this->assertFalse($correccion->estaFirmada());
        $this->assertTrue($original->fresh()->estaFirmada());
        $this->comoUsuario('dra.ana@sonrisa.demo')->post("/atenciones/{$original->uuid}/corregir")->assertStatus(409);
    }

    public function test_un_borrador_no_se_corrige_se_edita(): void
    {
        $atencion = $this->crearBorrador();

        $this->comoUsuario('dra.ana@sonrisa.demo')->post("/atenciones/{$atencion->uuid}/corregir")->assertStatus(409);
    }

    public function test_el_motivo_de_consulta_es_obligatorio(): void
    {
        $this->comoUsuario('dra.ana@sonrisa.demo')
            ->post("/pacientes/{$this->paciente->uuid}/atenciones", $this->datos(['motivo_consulta' => '']))
            ->assertSessionHasErrors('motivo_consulta');
    }

    public function test_recepcion_no_puede_registrar_atenciones(): void
    {
        $this->comoUsuario('recepcion@sonrisa.demo')
            ->post("/pacientes/{$this->paciente->uuid}/atenciones", $this->datos())
            ->assertForbidden();
    }

    public function test_un_odontologo_de_otra_clinica_no_ve_ni_firma_la_atencion(): void
    {
        $atencion = $this->crearBorrador();

        $this->comoUsuario('dr.carlos@norte.demo')->get("/atenciones/{$atencion->uuid}")->assertNotFound();
        $this->comoUsuario('dr.carlos@norte.demo')->post("/atenciones/{$atencion->uuid}/firmar")->assertNotFound();
    }
}
