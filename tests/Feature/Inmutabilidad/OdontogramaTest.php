<?php

namespace Tests\Feature\Inmutabilidad;

use App\Domain\Odontograma\Modelos\Odontograma;
use Database\Seeders\Catalogos\CatalogoPiezaFdiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * CLAUDE.md 2.3. Usa un hallazgo FICTICIO creado solo dentro de la prueba
 * (código PRUEBA-NO-NORMATIVO): el catálogo real de la NTS 188 no se inventa.
 */
#[Group('inmutabilidad')]
class OdontogramaTest extends TestCase
{
    use RefreshDatabase;

    private function preparar(): array
    {
        $this->seed(CatalogoPiezaFdiSeeder::class);
        $this->comoEmpresa($this->crearEmpresa('20000000001', 'Clínica A'));
        $atencion = $this->crearAtencionBorrador();
        $hallazgoFicticio = DB::table('catalogo_hallazgo')->insertGetId([
            'codigo' => 'PRUEBA-NO-NORMATIVO', 'nombre' => 'Solo para pruebas', 'color' => 'rojo',
            'ambito' => 'superficie', 'norma' => 'ficticia', 'vigente_desde' => '2000-01-01',
        ]);

        return [$atencion, $hallazgoFicticio];
    }

    private function inicial($atencion): Odontograma
    {
        return Odontograma::create([
            'historia_clinica_id' => $atencion->historia_clinica_id,
            'atencion_id' => $atencion->id,
            'tipo' => Odontograma::TIPO_INICIAL,
            'dentadura' => 'permanente',
        ]);
    }

    public function test_solo_puede_existir_un_odontograma_inicial_por_historia(): void
    {
        [$atencion] = $this->preparar();
        $this->inicial($atencion);

        $this->assertRechazadoPorBaseDeDatos(fn () => $this->inicial($atencion), 'odontograma_un_inicial_por_historia');
    }

    public function test_un_odontograma_firmado_no_admite_cambios_ni_nuevos_hallazgos(): void
    {
        [$atencion, $hallazgo] = $this->preparar();
        $odontograma = $this->inicial($atencion);
        $odontograma->hallazgos()->create([
            'pieza_fdi' => 16, 'superficie' => 'oclusal_incisal',
            'catalogo_hallazgo_id' => $hallazgo, 'posicion_recuadro' => 'superior',
        ]);
        $odontograma->update(['firmado_en' => now()]);

        $this->assertRechazadoPorBaseDeDatos(fn () => DB::table('odontograma')->where('id', $odontograma->id)->update(['dentadura' => 'mixta']));
        $this->assertRechazadoPorBaseDeDatos(fn () => DB::table('hallazgo')->where('odontograma_id', $odontograma->id)->update(['estado' => 'malo']));
        $this->assertRechazadoPorBaseDeDatos(fn () => DB::table('hallazgo')->where('odontograma_id', $odontograma->id)->delete());
        $this->assertRechazadoPorBaseDeDatos(fn () => DB::table('hallazgo')->insert([
            'empresa_id' => $odontograma->empresa_id, 'odontograma_id' => $odontograma->id, 'pieza_fdi' => 11,
            'catalogo_hallazgo_id' => $hallazgo, 'posicion_recuadro' => 'superior',
        ]));
    }

    public function test_una_pieza_fdi_inexistente_es_rechazada_por_la_base(): void
    {
        [$atencion, $hallazgo] = $this->preparar();
        $odontograma = $this->inicial($atencion);

        $this->assertRechazadoPorBaseDeDatos(fn () => $odontograma->hallazgos()->create([
            'pieza_fdi' => 19, 'catalogo_hallazgo_id' => $hallazgo, 'posicion_recuadro' => 'superior',
        ]));
    }
}
