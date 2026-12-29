<?php

namespace Database\Seeders;

use Database\Seeders\Catalogos\CatalogoHallazgoNts188Seeder;
use Database\Seeders\Catalogos\CatalogoPiezaFdiSeeder;
use Database\Seeders\Demo\ClinicasDemoSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            CatalogoPiezaFdiSeeder::class,
            CatalogoHallazgoNts188Seeder::class,
            RolesYPermisosSeeder::class,
            // Pendientes: CIE-10 (MINSA), CPMS, DIGEMID. Se cargan desde la fuente oficial.
        ]);

        // Clínicas y pacientes ficticios, solo en local, para demostración.
        if (app()->environment('local')) {
            $this->call(ClinicasDemoSeeder::class);
        }
    }
}
