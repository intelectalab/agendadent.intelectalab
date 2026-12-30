<?php

namespace App\Console\Commands;

use App\Domain\Empresa\Modelos\Empresa;
use App\Domain\Mensajeria\Acciones\EnviarMensaje;
use App\Support\Tenancy\ContextoEmpresa;
use Illuminate\Console\Command;

/** Recordatorios automáticos por WhatsApp: citas de mañana y controles por vencer, clínica por clínica. */
class EnviarRecordatorios extends Command
{
    protected $signature = 'agendadent:recordatorios';

    protected $description = 'Envía por WhatsApp los recordatorios de cita (un día antes) y de control';

    public function handle(ContextoEmpresa $contexto, EnviarMensaje $enviar): int
    {
        foreach (Empresa::orderBy('id')->get() as $empresa) {
            $r = $contexto->ejecutarComo($empresa->id, fn () => $enviar->recordatoriosDelDia());
            $this->line(sprintf('%s: %d citas, %d controles, %d fallidos, %d sin permiso o sin celular',
                $empresa->nombre_comercial ?? $empresa->razon_social, $r['citas'], $r['controles'], $r['fallidos'], $r['omitidos']));
        }

        return self::SUCCESS;
    }
}
