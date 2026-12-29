<?php

namespace Tests\Feature\Inmutabilidad;

use App\Domain\HistoriaClinica\Modelos\Atencion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * CLAUDE.md 2.2 y 2.13; docs/plan-pruebas.md §3.
 * Las pruebas van contra la base de datos, sin pasar por el modelo: así se
 * comporta un comando de consola o un seeder.
 */
#[Group('inmutabilidad')]
class AtencionFirmadaTest extends TestCase
{
    use RefreshDatabase;

    private function atencionFirmada(): Atencion
    {
        $this->comoEmpresa($this->crearEmpresa('20000000001', 'Clínica A'));
        $atencion = $this->crearAtencionBorrador();
        $atencion->update(['firmada_en' => now(), 'firma_valor' => 'FIRMA-SIMULADA']);

        return $atencion;
    }

    public function test_una_atencion_en_borrador_se_puede_editar_y_firmar(): void
    {
        $this->comoEmpresa($this->crearEmpresa('20000000001', 'Clínica A'));
        $atencion = $this->crearAtencionBorrador();

        $atencion->update(['anamnesis' => 'Sin antecedentes relevantes']);
        $atencion->update(['firmada_en' => now()]);

        $this->assertTrue($atencion->fresh()->estaFirmada());
    }

    public function test_update_directo_en_base_a_una_atencion_firmada_es_rechazado(): void
    {
        $atencion = $this->atencionFirmada();

        $this->assertRechazadoPorBaseDeDatos(
            fn () => DB::table('atencion')->where('id', $atencion->id)->update(['motivo_consulta' => 'alterado']),
            'no admite UPDATE',
        );
        $this->assertSame('Control', DB::table('atencion')->where('id', $atencion->id)->value('motivo_consulta'));
    }

    public function test_delete_directo_en_base_a_una_atencion_firmada_es_rechazado(): void
    {
        $atencion = $this->atencionFirmada();

        $this->assertRechazadoPorBaseDeDatos(
            fn () => DB::table('atencion')->where('id', $atencion->id)->delete(),
            'no admite DELETE',
        );
    }

    public function test_no_hay_excepcion_para_escribir_corrige_atencion_id_en_la_firmada(): void
    {
        $atencion = $this->atencionFirmada();

        $this->assertRechazadoPorBaseDeDatos(
            fn () => DB::table('atencion')->where('id', $atencion->id)->update(['corrige_atencion_id' => $atencion->id]),
        );
    }

    public function test_corregir_crea_una_atencion_nueva_y_deja_la_original_intacta(): void
    {
        $original = $this->atencionFirmada();

        $correccion = Atencion::create([
            'historia_clinica_id' => $original->historia_clinica_id,
            'sede_id' => $original->sede_id,
            'profesional_id' => $original->profesional_id,
            'tipo' => 'continuadora',
            'motivo_consulta' => 'Corrección del acto anterior',
            'corrige_atencion_id' => $original->id,
        ]);

        $this->assertSame('Control', $original->fresh()->motivo_consulta);
        $this->assertSame($original->id, $correccion->corrige_atencion_id);
    }

    public function test_la_auditoria_de_acceso_no_admite_update_ni_delete(): void
    {
        $atencion = $this->atencionFirmada();
        $id = DB::table('auditoria_acceso')->insertGetId([
            'empresa_id' => $atencion->empresa_id, 'accion' => 'ver', 'recurso' => 'historia_clinica',
            'ocurrido_en' => now(),
        ]);

        $this->assertRechazadoPorBaseDeDatos(fn () => DB::table('auditoria_acceso')->where('id', $id)->update(['accion' => 'x']));
        $this->assertRechazadoPorBaseDeDatos(fn () => DB::table('auditoria_acceso')->where('id', $id)->delete());
    }
}
