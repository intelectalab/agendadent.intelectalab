<?php

namespace App\Domain\Acceso\Acciones;

use App\Domain\Acceso\Modelos\CuotaUso;
use App\Domain\Acceso\Modelos\Suscripcion;
use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Acceso\Excepciones\CuotaAgotada;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cuota mensual de las licencias temporales (2.18). Solo cuenta cuánto se hace: los
 * permisos no cambian. Se consulta al INICIAR un acto nuevo; nunca interrumpe uno en
 * curso ni bloquea leer una historia ya atendida.
 */
class ControlarCuota
{
    public static function periodo(): string
    {
        return now(config('agendadent.zona_horaria'))->format('Y-m');
    }

    /** Aplica una baja de licencia programada cuando llega su periodo. */
    public function aplicarPendiente(Usuario $usuario): Usuario
    {
        if ($usuario->licencia_pendiente && $usuario->licencia_pendiente_desde <= self::periodo()) {
            $usuario->forceFill(['tipo_licencia' => $usuario->licencia_pendiente, 'licencia_pendiente' => null, 'licencia_pendiente_desde' => null])->save();
        }

        return $usuario;
    }

    /** Suma un uso si hay cupo; si se agotó, avisa al administrador y lo impide. */
    public function consumir(?Usuario $usuario, string $tipo): void
    {
        if (! $usuario) {
            return;
        }
        $this->aplicarPendiente($usuario);
        if ($usuario->tipo_licencia !== 'temporal') {
            return;
        }
        [$columnaTope, $columnaUso, $nombre] = Suscripcion::CUOTAS[$tipo];
        $tope = Suscripcion::vigente()?->{$columnaTope};
        if ($tope === null) {
            return; // Sin tope contratado.
        }

        DB::transaction(function () use ($usuario, $columnaUso, $tope, $nombre) {
            CuotaUso::firstOrCreate(['usuario_id' => $usuario->id, 'periodo' => self::periodo()]);
            $cuota = CuotaUso::where('usuario_id', $usuario->id)->where('periodo', self::periodo())->lockForUpdate()->first();
            if ($cuota->{$columnaUso} >= $tope) {
                throw CuotaAgotada::para($usuario->id, $usuario->empresa_id, self::periodo(),
                    "{$usuario->nombre} usó las {$tope} {$nombre} de su licencia temporal este mes. Ya avisamos al administrador; puede pasarlo a licencia completa.");
            }
            $cuota->increment($columnaUso);
        });
    }

    /** Deja constancia del agotamiento para el panel del administrador. Se llama fuera de la transacción deshecha. */
    public static function registrarAviso(CuotaAgotada $e): void
    {
        $fila = DB::table('cuota_uso')->where('usuario_id', $e->usuarioId)->where('periodo', $e->periodo);
        if ($fila->exists()) {
            $fila->whereNull('agotada_avisada_en')->update(['agotada_avisada_en' => now()]);
        } else {
            DB::table('cuota_uso')->insert(['empresa_id' => $e->empresaId, 'usuario_id' => $e->usuarioId, 'periodo' => $e->periodo, 'agotada_avisada_en' => now(), 'creado_en' => now(), 'actualizado_en' => now()]);
        }
    }

    /** Uso del periodo frente a su tope, para la pantalla. */
    public function resumen(Usuario $usuario): array
    {
        $suscripcion = Suscripcion::vigente();
        $cuota = CuotaUso::where('usuario_id', $usuario->id)->where('periodo', self::periodo())->first();

        return collect(Suscripcion::CUOTAS)->map(fn ($c) => [
            'usado' => (int) ($cuota?->{$c[1]} ?? 0),
            'tope' => $suscripcion?->{$c[0]},
        ])->all();
    }

    /** ¿Hay cupo para una licencia más de ese tipo? */
    public function verificarCupoDeLicencia(string $tipo, ?int $exceptoUsuarioId = null): void
    {
        $tope = Suscripcion::vigente()?->{'licencias_'.($tipo === 'completa' ? 'completas' : ($tipo === 'temporal' ? 'temporales' : 'administrativas'))};
        if ($tope === null) {
            return;
        }
        $usadas = Usuario::where('empresa_id', app(\App\Support\Tenancy\ContextoEmpresa::class)->empresaId())->where('activo', true)
            ->where('tipo_licencia', $tipo)->when($exceptoUsuarioId, fn ($q) => $q->whereKeyNot($exceptoUsuarioId))->count();
        if ($usadas >= $tope) {
            $nombres = ['completa' => 'completas', 'temporal' => 'temporales', 'administrativa' => 'administrativas'];
            throw ValidationException::withMessages(['tipo_licencia' => "El plan contratado incluye {$tope} licencias {$nombres[$tipo]} y ya están en uso."]);
        }
    }
}
