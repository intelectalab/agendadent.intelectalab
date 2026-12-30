<?php

namespace Tests\Feature\Acceso;

use App\Domain\Acceso\Modelos\CuotaUso;
use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Agenda\Modelos\Sillon;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LicenciasYCuotasTest extends TestCase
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

    public function test_licencia_temporal_tiene_los_mismos_permisos_y_una_cuota_que_no_interrumpe_lo_iniciado(): void
    {
        $this->artisan('agendadent:suscripcion', ['ruc' => '20999999901', 'plan' => 'clinica', '--cuota-citas' => 1])->assertSuccessful();

        $luis = Usuario::where('correo', 'dr.luis@sonrisa.demo')->first();
        $admin = Usuario::where('correo', 'admin@sonrisa.demo')->first();
        $permisosAntes = $luis->tienePermiso('registrar_atencion');

        // Subir a temporal desde completa se programa para el mes siguiente.
        $roles = $luis->roles()->pluck('rol.id')->all();
        $this->actingAs($admin)->put("/usuarios/{$luis->uuid}", ['nombre' => $luis->nombre, 'roles' => $roles, 'activo' => 1, 'licencia' => 'temporal', 'profesional' => ['numero_colegiatura' => '12345']])->assertSessionHasNoErrors();
        $luis->refresh();
        $this->assertSame('completa', $luis->tipo_licencia);
        $this->assertSame('temporal', $luis->licencia_pendiente);

        // Llega el periodo: ya es temporal, con los mismos permisos clínicos.
        DB::table('usuario')->where('id', $luis->id)->update(['licencia_pendiente_desde' => now('America/Lima')->format('Y-m')]);
        $p = $this->en(fn () => Profesional::where('usuario_id', $luis->id)->first());
        $paciente = $this->en(fn () => Paciente::orderBy('id')->skip(1)->first());
        $sillones = $this->en(fn () => Sillon::orderBy('nombre')->get());
        $fecha = now('America/Lima')->addDays(4)->format('Y-m-d');
        $cita = fn ($hora, $sillon) => ['paciente' => $paciente->uuid, 'profesional' => $p->uuid, 'sillon' => $sillones[$sillon]->uuid, 'fecha' => $fecha, 'hora' => $hora, 'duracion' => 30, 'motivo' => 'Control'];

        $this->actingAs(Usuario::where('correo', 'recepcion@sonrisa.demo')->first())->post('/agenda/citas', $cita('09:00', 0))->assertSessionHasNoErrors();
        $this->assertSame('temporal', $luis->fresh()->tipo_licencia);
        $this->assertSame($permisosAntes, $luis->fresh()->tienePermiso('registrar_atencion'));

        // Segunda cita del mes: cuota agotada, se impide y se avisa al administrador.
        $this->post('/agenda/citas', $cita('11:00', 1))->assertSessionHasErrors('cuota');
        $this->assertNotNull($this->en(fn () => CuotaUso::where('usuario_id', $luis->id)->value('agotada_avisada_en')));
        $this->actingAs($admin)->get('/suscripcion')->assertOk()->assertSee('1 / 1')->assertSee('agotó su cuota');

        // El contador no se reescribe hacia atrás.
        $this->assertRechazadoPorBaseDeDatos(fn () => $this->en(fn () => DB::table('cuota_uso')->where('usuario_id', $luis->id)->update(['citas_usadas' => 0])));

        // Subir a completa es inmediato y libera.
        $this->put("/usuarios/{$luis->uuid}", ['nombre' => $luis->nombre, 'roles' => $roles, 'activo' => 1, 'licencia' => 'completa', 'profesional' => ['numero_colegiatura' => '12345']])->assertSessionHasNoErrors();
        $this->assertSame('completa', $luis->fresh()->tipo_licencia);
        $this->actingAs(Usuario::where('correo', 'recepcion@sonrisa.demo')->first())->post('/agenda/citas', $cita('11:00', 1))->assertSessionHasNoErrors();
    }

    public function test_el_tope_de_licencias_del_contrato_se_respeta(): void
    {
        $completas = Usuario::where('empresa_id', DB::table('empresa')->where('ruc', '20999999901')->value('id'))->where('activo', true)->where('tipo_licencia', 'completa')->count();
        $this->artisan('agendadent:suscripcion', ['ruc' => '20999999901', 'plan' => 'consultorio', '--completas' => $completas])->assertSuccessful();
        $rolTitular = DB::table('rol')->where('codigo', 'odontologo_titular')->value('id');
        $this->actingAs(Usuario::where('correo', 'admin@sonrisa.demo')->first())->post('/usuarios', [
            'nombre' => 'Dra. Nueva', 'correo' => 'nueva@sonrisa.demo', 'roles' => [$rolTitular], 'licencia' => 'completa',
            'profesional' => ['tipo_documento' => 'DNI', 'numero_documento' => '44556677', 'nombres' => 'Nueva', 'apellidos' => 'Pérez', 'numero_colegiatura' => '99887'],
        ])->assertSessionHasErrors('tipo_licencia');
    }
}
