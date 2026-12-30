<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * Copia de seguridad de la base con pg_dump (formato comprimido de PostgreSQL).
 * Se programa a diario en routes/console.php y borra las copias más antiguas que
 * los días configurados. Restaurar: pg_restore --clean -d agendadent archivo.dump
 */
class RespaldarBaseDeDatos extends Command
{
    protected $signature = 'agendadent:respaldo {--dias= : Días que se conservan las copias}';

    protected $description = 'Hace una copia de seguridad de la base de datos y borra las antiguas';

    public function handle(): int
    {
        $db = config('database.connections.'.config('database.default'));
        if (($db['driver'] ?? null) !== 'pgsql') {
            $this->error('La copia de seguridad solo está preparada para PostgreSQL.');

            return self::FAILURE;
        }

        $carpeta = config('agendadent.respaldos.carpeta');
        File::ensureDirectoryExists($carpeta, 0700);
        $archivo = $carpeta.'/agendadent-'.now(config('agendadent.zona_horaria'))->format('Y-m-d_His').'.dump';

        $resultado = Process::timeout(3600)
            ->env(['PGPASSWORD' => (string) ($db['password'] ?? '')])
            ->run([
                config('agendadent.respaldos.pg_dump'), '--format=custom', '--no-owner',
                '--host='.$db['host'], '--port='.$db['port'], '--username='.$db['username'],
                '--file='.$archivo, $db['database'],
            ]);

        if (! $resultado->successful()) {
            File::delete($archivo);
            $this->error('Falló pg_dump: '.trim($resultado->errorOutput()));

            return self::FAILURE;
        }
        @chmod($archivo, 0600);

        $dias = (int) ($this->option('dias') ?? config('agendadent.respaldos.dias'));
        $borradas = 0;
        foreach (File::glob($carpeta.'/agendadent-*.dump') as $viejo) {
            if (filemtime($viejo) < now()->subDays($dias)->getTimestamp()) {
                File::delete($viejo);
                $borradas++;
            }
        }

        $this->info('Copia creada: '.$archivo.' ('.round(filesize($archivo) / 1024).' KB). Copias antiguas borradas: '.$borradas.'.');

        return self::SUCCESS;
    }
}
