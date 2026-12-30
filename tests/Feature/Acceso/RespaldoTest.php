<?php

namespace Tests\Feature\Acceso;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class RespaldoTest extends TestCase
{
    public function test_crea_la_copia_y_borra_las_antiguas(): void
    {
        $carpeta = sys_get_temp_dir().'/agendadent-respaldo-prueba';
        File::deleteDirectory($carpeta);
        config(['agendadent.respaldos.carpeta' => $carpeta]);
        File::ensureDirectoryExists($carpeta);
        $viejo = $carpeta.'/agendadent-2000-01-01_000000.dump';
        File::put($viejo, 'x');
        touch($viejo, now()->subDays(30)->getTimestamp());

        $this->artisan('agendadent:respaldo', ['--dias' => 14])->assertSuccessful();

        $copias = File::glob($carpeta.'/agendadent-*.dump');
        $this->assertCount(1, $copias);
        $this->assertFileDoesNotExist($viejo);
        $this->assertStringStartsWith('PGDMP', File::get($copias[0]));
        File::deleteDirectory($carpeta);
    }
}
