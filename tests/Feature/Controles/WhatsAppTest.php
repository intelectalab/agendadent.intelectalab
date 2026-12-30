<?php

namespace Tests\Feature\Controles;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Controles\Modelos\ControlProgramado;
use App\Domain\Controles\Modelos\PreferenciaContacto;
use App\Domain\Mensajeria\Modelos\MensajeEnviado;
use App\Integrations\WhatsApp\WhatsAppCloud;
use App\Integrations\WhatsApp\WhatsAppSimulado;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ClinicasDemoSeeder::class);
        app(ContextoEmpresa::class)->limpiar();
        WhatsAppSimulado::$enviados = [];
    }

    private function en(callable $f): mixed
    {
        return app(ContextoEmpresa::class)->ejecutarComo(DB::table('empresa')->where('ruc', '20999999901')->value('id'), $f);
    }

    public function test_el_comando_recuerda_las_citas_de_manana_una_sola_vez_y_sin_datos_clinicos(): void
    {
        $manana = $this->en(fn () => Cita::whereIn('estado', ['programada', 'confirmada'])->whereBetween('inicia_en', [now('America/Lima')->addDay()->startOfDay()->utc(), now('America/Lima')->addDay()->endOfDay()->utc()])->count());
        $this->assertGreaterThan(0, $manana);

        $this->artisan('agendadent:recordatorios')->assertSuccessful();
        $citas = $this->en(fn () => MensajeEnviado::where('origen', 'cita')->get());
        $this->assertCount($manana, $citas);
        $this->assertSame('enviado', $citas->first()->estado);
        $this->assertStringStartsWith('51', $citas->first()->telefono);
        $texto = json_encode(array_column(WhatsAppSimulado::$enviados, 'variables'), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Dolor', $texto);
        $this->assertStringNotContainsString('Endodoncia', $texto);

        $this->artisan('agendadent:recordatorios')->assertSuccessful();
        $this->assertSame($manana, $this->en(fn () => MensajeEnviado::where('origen', 'cita')->count()));
    }

    public function test_respeta_la_preferencia_de_contacto_y_avisa_controles_por_vencer(): void
    {
        $control = $this->en(function () {
            $c = ControlProgramado::where('estado', 'programado')->first();
            $c->forceFill(['vence_el' => now()->addDays(3)->toDateString()])->save();
            PreferenciaContacto::create(['paciente_id' => Cita::where('estado', 'programada')->where('paciente_id', '!=', $c->paciente_id)->value('paciente_id'), 'acepta_recordatorios' => false]);

            return $c;
        });
        $this->artisan('agendadent:recordatorios')->assertSuccessful();
        $this->en(function () use ($control) {
            $this->assertSame('avisado', $control->refresh()->estado);
            $this->assertSame(1, MensajeEnviado::where('origen', 'control')->where('referencia_id', $control->id)->count());
            $bloqueado = PreferenciaContacto::where('acepta_recordatorios', false)->value('paciente_id');
            $this->assertSame(0, MensajeEnviado::where('paciente_id', $bloqueado)->count());
        });
    }

    public function test_la_bitacora_no_se_borra_y_recepcion_puede_lanzar_el_envio(): void
    {
        $this->actingAs(Usuario::where('correo', 'recepcion@sonrisa.demo')->first())
            ->post('/mensajes/recordatorios')->assertRedirect('/mensajes');
        $this->actingAs(Usuario::where('correo', 'recepcion@sonrisa.demo')->first())
            ->get('/mensajes')->assertOk()->assertSee('Modo simulado')->assertSee('Recordatorio de cita');
        $this->en(fn () => $this->assertRechazadoPorBaseDeDatos(fn () => MensajeEnviado::first()->delete()));
        $this->actingAs(Usuario::where('correo', 'dr.luis@sonrisa.demo')->first())->get('/mensajes')->assertForbidden();
    }

    public function test_cliente_de_meta_y_webhook_de_estados(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.ABC']]])]);
        $id = (new WhatsAppCloud(['version' => 'v23.0', 'phone_number_id' => '123', 'token' => 't', 'idioma' => 'es']))
            ->enviarPlantilla('51987654321', 'recordatorio_cita', ['Ana', 'Clínica']);
        $this->assertSame('wamid.ABC', $id);
        Http::assertSent(fn ($r) => $r->url() === 'https://graph.facebook.com/v23.0/123/messages' && $r['template']['name'] === 'recordatorio_cita' && $r['to'] === '51987654321');

        $this->artisan('agendadent:recordatorios');
        $mensaje = $this->en(fn () => MensajeEnviado::first());
        config(['agendadent.whatsapp.app_secret' => 'secreto']);
        $cuerpo = json_encode(['entry' => [['changes' => [['value' => ['statuses' => [['id' => $mensaje->proveedor_id, 'status' => 'read']]]]]]]]);
        $this->call('POST', '/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256=malo'], $cuerpo)->assertForbidden();
        $this->call('POST', '/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $cuerpo, 'secreto')], $cuerpo)->assertNoContent();
        $this->assertSame('leido', $this->en(fn () => $mensaje->refresh()->estado));
    }
}
