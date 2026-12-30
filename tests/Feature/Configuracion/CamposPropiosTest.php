<?php

namespace Tests\Feature\Configuracion;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Campos\Modelos\CampoPersonalizado;
use App\Domain\Campos\Modelos\ValorCampoPersonalizado;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CamposPropiosTest extends TestCase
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

    public function test_campos_propios_se_agregan_validan_y_siguen_la_firma_de_la_atencion(): void
    {
        $admin = Usuario::where('correo', 'admin@sonrisa.demo')->first();
        $this->actingAs(Usuario::where('correo', 'recepcion@sonrisa.demo')->first())->get('/campos-propios')->assertForbidden();

        $this->actingAs($admin)->post('/campos-propios', ['ambito' => 'paciente', 'tipo' => 'seleccion', 'etiqueta' => '¿Cómo nos conoció?', 'opciones' => "Facebook\nRecomendación", 'obligatorio' => 1])->assertSessionHasNoErrors();
        $this->post('/campos-propios', ['ambito' => 'atencion', 'tipo' => 'texto', 'etiqueta' => 'Anamnesis'])->assertSessionHasErrors('etiqueta');
        $this->post('/campos-propios', ['ambito' => 'atencion', 'tipo' => 'seleccion', 'etiqueta' => 'Color', 'opciones' => 'Solo una'])->assertSessionHasErrors('opciones');
        $this->post('/campos-propios', ['ambito' => 'atencion', 'tipo' => 'numero', 'etiqueta' => 'Escala de dolor'])->assertSessionHasNoErrors();
        $conocio = $this->en(fn () => CampoPersonalizado::where('clave', 'como_nos_conocio')->firstOrFail());
        $dolor = $this->en(fn () => CampoPersonalizado::where('clave', 'escala_de_dolor')->firstOrFail());

        $paciente = $this->en(fn () => Paciente::orderBy('id')->first());
        $this->actingAs(Usuario::where('correo', 'recepcion@sonrisa.demo')->first())->get("/pacientes/{$paciente->uuid}")->assertSee('¿Cómo nos conoció?');
        $this->post("/campos-propios/paciente/{$paciente->uuid}", ['campos' => [$conocio->uuid => 'Volante']])->assertSessionHasErrors();
        $this->post("/campos-propios/paciente/{$paciente->uuid}", ['campos' => [$conocio->uuid => 'Facebook']])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Facebook', $this->en(fn () => CampoPersonalizado::valores('paciente', $paciente->id)[$conocio->id]));

        // En una atención firmada el valor no se toca, ni por la aplicación ni directo en la base.
        $firmada = $this->en(fn () => Atencion::whereNotNull('firmada_en')->first());
        $this->actingAs(Usuario::where('correo', 'dra.ana@sonrisa.demo')->first())
            ->post("/campos-propios/atencion/{$firmada->uuid}", ['campos' => [$dolor->uuid => 5]])->assertSessionHasErrors('campos');
        $this->assertRechazadoPorBaseDeDatos(fn () => $this->en(fn () => ValorCampoPersonalizado::create(['campo_id' => $dolor->id, 'entidad_id' => $firmada->id, 'valor' => '3'])));

        // El campo no cambia de tipo una vez creado.
        $this->assertRechazadoPorBaseDeDatos(fn () => $this->en(fn () => DB::table('campo_personalizado')->where('id', $dolor->id)->update(['tipo' => 'texto'])));
    }
}
