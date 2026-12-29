<?php

namespace Tests\Feature\Normativa;

use App\Domain\Catalogos\Modelos\PiezaFdi;
use Database\Seeders\Catalogos\CatalogoHallazgoNts188Seeder;
use Database\Seeders\Catalogos\CatalogoPiezaFdiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('normativa')]
class CatalogosTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_catalogo_fdi_tiene_32_permanentes_y_20_deciduas(): void
    {
        $this->seed(CatalogoPiezaFdiSeeder::class);

        $this->assertSame(32, PiezaFdi::where('denticion', 'permanente')->count());
        $this->assertSame(20, PiezaFdi::where('denticion', 'decidua')->count());
        $this->assertTrue(PiezaFdi::esValida(11));
        $this->assertTrue(PiezaFdi::esValida(85));
        $this->assertFalse(PiezaFdi::esValida(19));
        $this->assertFalse(PiezaFdi::esValida(56));
    }

    public function test_sin_el_texto_oficial_el_catalogo_nts_188_queda_vacio(): void
    {
        $this->seed(CatalogoHallazgoNts188Seeder::class);

        $this->assertSame(0, DB::table('catalogo_hallazgo')->count());
    }

    public function test_el_color_del_hallazgo_solo_admite_la_simbologia_normada(): void
    {
        $this->assertRechazadoPorBaseDeDatos(fn () => DB::table('catalogo_hallazgo')->insert([
            'codigo' => 'X', 'nombre' => 'X', 'color' => 'verde', 'ambito' => 'pieza',
            'norma' => 'ficticia', 'vigente_desde' => '2000-01-01',
        ]));
    }
}
