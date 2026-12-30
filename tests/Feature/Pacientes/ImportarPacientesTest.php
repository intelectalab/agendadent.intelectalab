<?php

namespace Tests\Feature\Pacientes;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ContextoEmpresa;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class ImportarPacientesTest extends TestCase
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

    public function test_revisa_el_excel_muestra_observaciones_y_registra_solo_lo_valido(): void
    {
        $existente = $this->en(fn () => Paciente::where('tipo_documento', 'DNI')->whereNotNull('numero_documento')->first());
        $ruta = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        $w = new Writer;
        $w->openToFile($ruta);
        $w->addRow(Row::fromValues(['DNI', 'Nombres', 'Apellido Paterno', 'Apellido materno', 'Fecha de nacimiento', 'Sexo', 'Celular', 'Notas']));
        $w->addRow(Row::fromValues([4567890, 'ROSA', 'flores', 'Ríos', new \DateTimeImmutable('1990-04-12'), 'Femenino', '987654321', 'x']));
        $w->addRow(Row::fromValues(['87654321', 'Juan', 'Pérez', '', '15/08/1985', 'M', '', '']));
        $w->addRow(Row::fromValues(['87654321', 'Juan', 'Pérez', '', '15/08/1985', 'M', '', '']));
        $w->addRow(Row::fromValues([$existente->numero_documento, 'Otra', 'Persona', '', '01/01/2000', 'F', '', '']));
        $w->addRow(Row::fromValues(['11223344', 'Sin', 'Fecha', '', '', 'X', '', '']));
        $w->close();

        $this->actingAs(Usuario::where('correo', 'recepcion@sonrisa.demo')->first())->get('/pacientes/importar')->assertForbidden();
        $admin = Usuario::where('correo', 'admin@sonrisa.demo')->first();
        $r = $this->actingAs($admin)->post('/pacientes/importar', ['archivo' => new UploadedFile($ruta, 'pacientes.xlsx', null, null, true)]);
        $r->assertOk()->assertSee('Listos para importar')->assertSee('Columnas que no se importan: Notas')
            ->assertSee('documento repetido en la fila 3')->assertSee('Ya existe un paciente con ese documento');
        $this->assertCount(2, $r->viewData('revision')['validas']);
        $this->assertCount(3, $r->viewData('revision')['errores']);
        $token = $r->viewData('token');

        $antes = $this->en(fn () => Paciente::count());
        $this->post('/pacientes/importar/confirmar', ['token' => $token])->assertRedirect('/pacientes');
        $this->assertSame($antes + 2, $this->en(fn () => Paciente::count()));
        $rosa = $this->en(fn () => Paciente::where('numero_documento', '04567890')->first());
        $this->assertSame('Rosa', $rosa->nombres);
        $this->assertSame('Flores', $rosa->apellido_paterno);
        $this->assertSame('1990-04-12', $rosa->fecha_nacimiento->toDateString());
        $this->assertNotNull($this->en(fn () => $rosa->historiaClinica));
        $this->assertNull($rosa->validado_reniec_en);

        // El mismo token no sirve dos veces.
        $this->post('/pacientes/importar/confirmar', ['token' => $token])->assertSessionHasErrors('archivo');
    }

    public function test_csv_con_punto_y_coma_y_plantilla(): void
    {
        $admin = Usuario::where('correo', 'admin@sonrisa.demo')->first();
        $this->actingAs($admin)->get('/pacientes/importar/plantilla')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $ruta = tempnam(sys_get_temp_dir(), 'imp').'.csv';
        file_put_contents($ruta, "tipo_documento;numero_documento;nombres;apellido_paterno;fecha_nacimiento;sexo\nCE;ABC12345;Ana;Lima;1975-02-03;F\n");
        $r = $this->post('/pacientes/importar', ['archivo' => new UploadedFile($ruta, 'p.csv', 'text/csv', null, true)])->assertOk();
        $this->assertCount(1, $r->viewData('revision')['validas']);
    }
}
