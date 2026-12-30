<?php

namespace Tests\Feature\Laboratorio;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Esterilizacion\Modelos\Ciclo;
use App\Domain\Esterilizacion\Modelos\DocumentoRegulatorio;
use App\Domain\Esterilizacion\Modelos\Equipo;
use App\Domain\Esterilizacion\Modelos\Paquete;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EsterilizacionTest extends TestCase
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

    private function ciclo(string $equipo, string $resultado, array $paquetes): Ciclo
    {
        $this->post('/esterilizacion/ciclos', [
            'equipo' => $equipo, 'programa' => '134 °C envuelto', 'inicio_en' => now()->subHour()->format('Y-m-d H:i'), 'fin_en' => now()->format('Y-m-d H:i'),
            'resultado' => $resultado, 'paquetes' => $paquetes, 'caduca_el' => now()->addDays(30)->toDateString(),
            'control_tipo' => 'quimico_clase_4', 'control_resultado' => $resultado,
        ])->assertSessionHasNoErrors();

        return $this->en(fn () => Ciclo::latest('id')->first());
    }

    public function test_cadena_completa_y_reglas_de_la_bitacora(): void
    {
        $this->como('asistente@sonrisa.demo')->post('/esterilizacion/equipos', ['nombre' => 'Autoclave 1', 'clase' => 'B', 'frecuencia_biologico_dias' => 7])->assertRedirect();
        $equipo = $this->en(fn () => Equipo::first());

        $ok = $this->ciclo($equipo->uuid, 'conforme', ['Kit examen', 'Kit cirugía']);
        $this->assertSame(1, $ok->numero_ciclo);
        $malo = $this->ciclo($equipo->uuid, 'no_conforme', ['Kit profilaxis']);
        $this->assertSame(2, $malo->numero_ciclo);
        $this->assertSame('descartado', $this->en(fn () => Paquete::where('ciclo_id', $malo->id)->value('estado')));
        $codigoMalo = $this->en(fn () => Paquete::where('ciclo_id', $malo->id)->value('codigo'));
        [$p1, $p2] = $this->en(fn () => Paquete::where('ciclo_id', $ok->id)->orderBy('codigo')->pluck('codigo')->all());

        // Uso en la atención: solo paquetes válidos.
        $paciente = $this->en(fn () => Paciente::orderBy('id')->first());
        $this->como('dra.ana@sonrisa.demo')->post("/pacientes/{$paciente->uuid}/atenciones", ['tipo' => 'continuadora', 'motivo_consulta' => 'Exodoncia'])->assertRedirect();
        $atencion = $this->en(fn () => Atencion::latest('id')->first());
        $this->post("/atenciones/{$atencion->uuid}/paquetes", ['codigo' => $codigoMalo])->assertSessionHasErrors('codigo');
        $this->post("/atenciones/{$atencion->uuid}/paquetes", ['codigo' => strtolower($p1)])->assertSessionHasNoErrors();
        $this->post("/atenciones/{$atencion->uuid}/paquetes", ['codigo' => $p1])->assertSessionHasErrors('codigo');
        $this->get("/atenciones/{$atencion->uuid}")->assertSee($p1);

        // Trazabilidad desde el paciente hasta el responsable.
        $this->como('asistente@sonrisa.demo')->get('/esterilizacion/trazabilidad?paciente='.$paciente->numero_documento)
            ->assertOk()->assertSee($p1)->assertSee('Autoclave 1')->assertSee('Kelly Ramos')->assertSee($paciente->nombreCompleto());

        // Un ciclo cerrado no se edita ni se borra; se anula con motivo y descarta lo no usado.
        $this->assertRechazadoPorBaseDeDatos(fn () => DB::table('ciclo_esterilizacion')->where('id', $ok->id)->update(['temperatura' => 121]));
        $this->assertRechazadoPorBaseDeDatos(fn () => DB::table('ciclo_esterilizacion')->where('id', $ok->id)->delete());
        $this->assertRechazadoPorBaseDeDatos(fn () => DB::table('paquete_esterilizado')->where('codigo', $codigoMalo)->update(['estado' => 'disponible']));
        $this->assertRechazadoPorBaseDeDatos(fn () => DB::table('control_esterilizacion')->delete());
        $this->post("/esterilizacion/ciclos/{$ok->uuid}/anular", [])->assertSessionHasErrors('motivo');
        $this->post("/esterilizacion/ciclos/{$ok->uuid}/anular", ['motivo' => 'Indicador mal leído'])->assertSessionHasNoErrors();
        $this->assertSame('descartado', $this->en(fn () => Paquete::where('codigo', $p2)->value('estado')));
        $this->assertSame('usado', $this->en(fn () => Paquete::where('codigo', $p1)->value('estado')));
        $this->get("/esterilizacion/ciclos/{$ok->uuid}")->assertOk()->assertSee($paciente->nombreCompleto());

        // Reparación: exige biológico hasta que se registre uno conforme.
        $this->post("/esterilizacion/equipos/{$equipo->uuid}/mantenimiento", ['tipo' => 'reparacion', 'realizado_el' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->get('/esterilizacion')->assertSee('falta el control biológico');
        $this->post('/esterilizacion/controles', ['equipo' => $equipo->uuid, 'tipo' => 'biologico', 'resultado' => 'conforme', 'realizado_en' => now()->format('Y-m-d H:i')])->assertSessionHasNoErrors();
        $this->assertFalse($equipo->fresh()->requiere_biologico);

        // Documentos: alerta por vencer y renovación.
        $this->post('/esterilizacion/documentos', ['tipo' => 'licencia_ipen', 'vence_el' => now()->addDays(10)->toDateString(), 'dias_alerta' => 30])->assertSessionHasNoErrors();
        $doc = $this->en(fn () => DocumentoRegulatorio::first());
        $this->assertSame('por_vencer', $doc->estado());
        $this->get('/esterilizacion')->assertSee('Licencia IPEN');
        $this->post('/esterilizacion/documentos', ['tipo' => 'licencia_ipen', 'vence_el' => now()->addYear()->toDateString(), 'dias_alerta' => 30, 'renueva' => $doc->uuid])->assertSessionHasNoErrors();
        $this->assertSame('renovado', $doc->fresh()->estado());
    }

    public function test_permisos(): void
    {
        $this->como('recepcion@sonrisa.demo')->get('/esterilizacion')->assertForbidden();
        $this->como('dra.ana@sonrisa.demo')->get('/esterilizacion')->assertOk();
    }
}
