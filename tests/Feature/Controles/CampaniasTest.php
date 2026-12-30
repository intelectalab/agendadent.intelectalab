<?php

namespace Tests\Feature\Controles;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Campanias\Modelos\Campania;
use App\Domain\Campanias\Modelos\CampaniaDestinatario;
use App\Domain\Mensajeria\Modelos\MensajeEnviado;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Integrations\WhatsApp\WhatsAppSimulado;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CampaniasTest extends TestCase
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

    public function test_vista_previa_consentimiento_envio_y_conversion(): void
    {
        $this->actingAs(Usuario::where('correo', 'recepcion@sonrisa.demo')->first());
        $this->post('/campanias', ['nombre' => 'X', 'tipo' => 'reactivacion', 'canal' => 'whatsapp'])->assertSessionHasErrors('meses_sin_venir');
        $this->post('/campanias', ['nombre' => 'Pendientes', 'tipo' => 'reactivacion', 'canal' => 'whatsapp', 'tratamiento_pendiente' => 1])->assertRedirect();
        $campania = $this->en(fn () => Campania::first());
        $destinos = $this->en(fn () => CampaniaDestinatario::where('campania_id', $campania->id)->get());
        $this->assertNotEmpty($destinos);
        // Nadie aceptó campañas todavía: la vista previa los muestra a todos como excluidos.
        $this->assertSame(['sin_consentimiento'], $destinos->pluck('motivo_exclusion')->unique()->values()->all());
        $this->get("/campanias/{$campania->uuid}")->assertOk()->assertSee('No aceptó recibir campañas');

        $paciente = $this->en(fn () => Paciente::find($destinos->first()->paciente_id));
        $this->en(fn () => $paciente->update(['telefono' => '987654321']));
        $this->en(fn () => Cita::where('paciente_id', $paciente->id)->where('inicia_en', '>=', now())->update(['estado' => 'cancelada']));
        $this->post("/pacientes/{$paciente->uuid}/preferencias", ['acepta_recordatorios' => 1, 'acepta_campanias' => 1])->assertRedirect();
        $this->post("/campanias/{$campania->uuid}/rearmar")->assertRedirect();
        $this->assertSame('pendiente', $this->en(fn () => CampaniaDestinatario::where('paciente_id', $paciente->id)->value('estado')));

        $this->post("/campanias/{$campania->uuid}/enviar")->assertRedirect();
        $this->assertCount(1, WhatsAppSimulado::$enviados);
        $this->assertStringNotContainsString('Endodoncia', json_encode(WhatsAppSimulado::$enviados));
        $this->assertSame('campania', $this->en(fn () => MensajeEnviado::latest('id')->value('origen')));
        $this->post("/campanias/{$campania->uuid}/enviar")->assertStatus(409);

        // Si saca cita después del mensaje, cuenta como que agendó.
        $this->travel(5)->minutes();
        $this->en(fn () => Cita::create(array_merge(Cita::first()->only(['sede_id', 'sillon_id', 'profesional_id', 'creada_por_id']), [
            'paciente_id' => $paciente->id, 'inicia_en' => now()->addDays(40)->setTime(14, 0), 'termina_en' => now()->addDays(40)->setTime(14, 30), 'estado' => 'programada',
        ])));
        $this->get("/campanias/{$campania->uuid}")->assertOk();
        $this->assertSame('agendo', $this->en(fn () => CampaniaDestinatario::where('paciente_id', $paciente->id)->value('estado')));

        // Retirar el consentimiento deja constancia y lo saca de la siguiente campaña.
        $this->post("/pacientes/{$paciente->uuid}/preferencias", ['acepta_recordatorios' => 1])->assertRedirect();
        $this->assertNotNull($this->en(fn () => DB::table('preferencia_contacto')->where('paciente_id', $paciente->id)->value('revocado_en')));
        $this->post('/campanias', ['nombre' => 'Otra', 'tipo' => 'reactivacion', 'canal' => 'whatsapp_manual', 'tratamiento_pendiente' => 1])->assertRedirect();
        $otra = $this->en(fn () => Campania::latest('id')->first());
        $this->assertSame('excluido', $this->en(fn () => CampaniaDestinatario::where('campania_id', $otra->id)->where('paciente_id', $paciente->id)->value('estado')));

        $this->actingAs(Usuario::where('correo', 'asistente@sonrisa.demo')->first())->get('/campanias')->assertForbidden();
    }
}
