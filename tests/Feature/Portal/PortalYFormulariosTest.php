<?php

namespace Tests\Feature\Portal;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Agenda\Modelos\Sillon;
use App\Domain\Cobranza\Modelos\Pago;
use App\Domain\Empresa\Modelos\Empresa;
use App\Domain\Formularios\Modelos\FormularioAdmision;
use App\Domain\Formularios\Modelos\FormularioRespuesta;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Domain\Portal\Modelos\SolicitudCita;
use App\Domain\Portal\Modelos\UsuarioPaciente;
use App\Mail\InvitacionPortal;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PortalYFormulariosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ClinicasDemoSeeder::class);
        app(ContextoEmpresa::class)->limpiar();
        Mail::fake();
    }

    private function en(callable $f, string $ruc = '20999999901'): mixed
    {
        return app(ContextoEmpresa::class)->ejecutarComo(DB::table('empresa')->where('ruc', $ruc)->value('id'), $f);
    }

    private function staff(string $correo): static
    {
        return $this->actingAs(Usuario::where('correo', $correo)->first(), 'web');
    }

    public function test_portal_invitacion_acceso_aislado_y_solicitud_que_no_ocupa_sillon(): void
    {
        $empresa = Empresa::where('ruc', '20999999901')->first();
        $norte = Empresa::where('ruc', '20999999902')->first();
        $paciente = $this->en(fn () => Paciente::orderBy('id')->first());   // tiene plan y pagos
        $otro = $this->en(fn () => Paciente::orderBy('id')->skip(1)->first());

        $this->staff('recepcion@sonrisa.demo')->post("/pacientes/{$paciente->uuid}/portal", ['correo' => 'Paciente@Correo.pe'])->assertSessionHasNoErrors();
        $enlace = null;
        Mail::assertSent(InvitacionPortal::class, function ($m) use (&$enlace) {
            $enlace = $m->enlace;

            return $m->hasTo('paciente@correo.pe');
        });
        $token = basename($enlace);
        $this->assertNull($this->en(fn () => UsuarioPaciente::where('token_activacion', $token)->first()), 'el token no se guarda en claro');

        // La sesión del personal no sirve en el portal.
        $this->get("/portal/{$empresa->uuid}")->assertRedirect("/portal/{$empresa->uuid}/ingresar");
        Auth::guard('web')->logout();

        $this->post("/portal/{$empresa->uuid}/activar/{$token}", ['clave' => 'clave123', 'clave_confirmation' => 'clave123'])->assertRedirect("/portal/{$empresa->uuid}");
        $this->post("/portal/{$empresa->uuid}/activar/{$token}", ['clave' => 'otra1234', 'clave_confirmation' => 'otra1234'])->assertStatus(410);

        $pago = $this->en(fn () => Pago::where('paciente_id', $paciente->id)->first());
        $this->get("/portal/{$empresa->uuid}")->assertOk()->assertSee(strtok($paciente->nombres, ' '))->assertSee('Constancia N.º '.$pago->numero_constancia)
            ->assertDontSee('Endodoncia')->assertDontSee('odontograma');
        $this->get("/portal/{$empresa->uuid}/constancias/{$pago->uuid}")->assertOk();
        $ajeno = $this->en(fn () => Pago::where('paciente_id', '<>', $paciente->id)->first());
        if ($ajeno) {
            $this->get("/portal/{$empresa->uuid}/constancias/{$ajeno->uuid}")->assertNotFound();
        }
        // La sesión del paciente no abre nada del personal ni del portal de otra clínica.
        $this->get('/pacientes')->assertRedirect('/login');
        $this->get("/portal/{$empresa->uuid}")->assertOk();
        $this->get("/portal/{$norte->uuid}")->assertRedirect("/portal/{$norte->uuid}/ingresar");
        app('auth')->forgetGuards();   // en producción cada petición empieza de cero

        // Pide cita: queda pendiente y no crea ninguna cita.
        $citas = $this->en(fn () => Cita::count());
        $sede = $this->en(fn () => DB::table('sede')->where('empresa_id', $empresa->id)->value('id'));
        $this->post("/portal/{$empresa->uuid}/solicitar-cita", ['sede' => $sede, 'fecha_preferida' => now(config('agendadent.zona_horaria'))->addDays(3)->toDateString(), 'franja_preferida' => 'tarde', 'motivo' => 'Control'])->assertSessionHasNoErrors()->assertRedirect("/portal/{$empresa->uuid}");
        $solicitud = $this->en(fn () => SolicitudCita::first());
        $this->assertSame('pendiente', $solicitud->estado);
        $this->assertSame($citas, $this->en(fn () => Cita::count()));
        Auth::guard('paciente')->logout();

        // Login con clave, y recepción confirma la solicitud desde la agenda.
        $this->post("/portal/{$empresa->uuid}/ingresar", ['correo' => 'paciente@correo.pe', 'clave' => 'mala'])->assertSessionHasErrors('correo');
        $this->post("/portal/{$empresa->uuid}/ingresar", ['correo' => 'paciente@correo.pe', 'clave' => 'clave123'])->assertRedirect("/portal/{$empresa->uuid}");
        Auth::guard('paciente')->logout();

        $this->staff('recepcion@sonrisa.demo')->get('/solicitudes-cita')->assertOk()->assertSee($paciente->nombreCompleto());
        $prof = $this->en(fn () => Profesional::first());
        $sillon = $this->en(fn () => Sillon::first());
        $this->post('/agenda/citas', ['paciente' => $paciente->uuid, 'profesional' => $prof->uuid, 'sillon' => $sillon->uuid, 'fecha' => $solicitud->fecha_preferida->toDateString(), 'hora' => '16:35', 'duracion' => 30, 'solicitud' => $solicitud->uuid])->assertSessionHasNoErrors();
        $this->assertSame('confirmada', $solicitud->fresh()->estado);

        // Quitar el acceso lo saca del portal.
        $this->post("/pacientes/{$paciente->uuid}/portal/revocar")->assertRedirect();
        Auth::guard('web')->logout();
        $this->post("/portal/{$empresa->uuid}/ingresar", ['correo' => 'paciente@correo.pe', 'clave' => 'clave123'])->assertSessionHasErrors('correo');
        $this->assertNotNull($otro);
    }

    public function test_formularios_versionados_con_alertas_y_respuesta_inmutable(): void
    {
        $paciente = $this->en(fn () => Paciente::orderBy('id')->first());
        $this->staff('admin@sonrisa.demo')->get('/formularios/nuevo?sugerido=1')->assertOk()->assertSee('alérgico');
        $campos = FormularioAdmision::normalizar(FormularioAdmision::SUGERIDO);
        $this->post('/formularios', ['nombre' => 'Ficha de ingreso', 'en_portal' => 1, 'campos' => $campos])->assertRedirect();
        $f1 = $this->en(fn () => FormularioAdmision::first());

        $r = [];
        foreach ($f1->campos as $c) {
            $r[$c['clave']] = match ($c['tipo']) { 'si_no' => 'no', 'opciones' => $c['opciones'][0], default => 'x' };
        }
        $alergia = collect($f1->campos)->firstWhere('tipo', 'si_no')['clave'];
        $this->staff('recepcion@sonrisa.demo')->post("/pacientes/{$paciente->uuid}/formularios/{$f1->uuid}", ['r' => array_merge($r, [$alergia => null])])->assertSessionHasErrors('r.'.$alergia);
        $this->post("/pacientes/{$paciente->uuid}/formularios/{$f1->uuid}", ['r' => array_merge($r, [$alergia => 'si'])])->assertRedirect();
        $resp = $this->en(fn () => FormularioRespuesta::first());
        $this->assertTrue($resp->tiene_alertas);

        // Nueva versión: la respuesta conserva las preguntas que contestó.
        $this->staff('admin@sonrisa.demo')->post('/formularios', ['nombre' => 'Ficha de ingreso', 'desde' => $f1->uuid, 'campos' => [['etiqueta' => 'Solo una pregunta', 'tipo' => 'texto']]])->assertRedirect();
        $this->assertFalse($f1->fresh()->activo);
        $this->assertSame(2, $this->en(fn () => FormularioAdmision::where('activo', true)->value('version')));
        $this->assertCount(count($campos), $resp->fresh()->campos);

        $this->assertRechazadoPorBaseDeDatos(fn () => DB::table('formulario_respuesta')->where('id', $resp->id)->update(['respuestas' => '{}']));
        $this->assertRechazadoPorBaseDeDatos(fn () => DB::table('formulario_admision')->where('id', $f1->id)->update(['campos' => '[]']));

        $this->staff('recepcion@sonrisa.demo')->post("/respuestas/{$resp->uuid}/revisar")->assertForbidden();
        $this->staff('dra.ana@sonrisa.demo')->get("/respuestas/{$resp->uuid}")->assertOk()->assertSee('piden atención');
        $this->post("/respuestas/{$resp->uuid}/revisar")->assertRedirect();
        $this->post("/respuestas/{$resp->uuid}/revisar")->assertStatus(409);
    }
}
