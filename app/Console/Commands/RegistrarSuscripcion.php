<?php

namespace App\Console\Commands;

use App\Domain\Acceso\Modelos\Suscripcion;
use App\Domain\Empresa\Modelos\Empresa;
use App\Support\Tenancy\ContextoEmpresa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Carga lo contratado por una clínica. Los números vienen del contrato firmado; el
 * sistema no inventa topes. Una opción omitida queda sin tope.
 */
class RegistrarSuscripcion extends Command
{
    protected $signature = 'agendadent:suscripcion {ruc : RUC de la clínica} {plan : consultorio, clinica o multisede}
        {--completas=} {--administrativas=} {--temporales=} {--sedes=} {--almacenamiento=}
        {--cuota-citas=} {--cuota-atenciones=} {--cuota-caja=} {--desde=} {--hasta=}';

    protected $description = 'Registra la suscripción vigente de una clínica (reemplaza la anterior)';

    public function handle(): int
    {
        $empresa = Empresa::where('ruc', $this->argument('ruc'))->first();
        if (! $empresa) {
            $this->error('No hay una clínica con ese RUC.');

            return self::FAILURE;
        }
        if (! in_array($this->argument('plan'), ['consultorio', 'clinica', 'multisede'], true)) {
            $this->error('El plan debe ser consultorio, clinica o multisede.');

            return self::FAILURE;
        }
        $n = fn ($o) => $this->option($o) === null || $this->option($o) === '' ? null : (int) $this->option($o);

        app(ContextoEmpresa::class)->ejecutarComo($empresa->id, function () use ($n) {
            DB::transaction(function () use ($n) {
                Suscripcion::where('estado', 'activa')->update(['estado' => 'vencida']);
                Suscripcion::create([
                    'plan' => $this->argument('plan'),
                    'licencias_completas' => $n('completas'), 'licencias_administrativas' => $n('administrativas'),
                    'licencias_temporales' => $n('temporales'), 'sedes_incluidas' => $n('sedes'), 'almacenamiento_gb' => $n('almacenamiento'),
                    'cuota_citas_temporal' => $n('cuota-citas'), 'cuota_atenciones_temporal' => $n('cuota-atenciones'), 'cuota_caja_temporal' => $n('cuota-caja'),
                    'vigente_desde' => $this->option('desde') ?: now(config('agendadent.zona_horaria'))->toDateString(),
                    'vigente_hasta' => $this->option('hasta') ?: null,
                    'estado' => 'activa',
                ]);
            });
        });
        $this->info("Suscripción {$this->argument('plan')} registrada para {$empresa->razon_social}.");

        return self::SUCCESS;
    }
}
