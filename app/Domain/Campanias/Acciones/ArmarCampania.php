<?php

namespace App\Domain\Campanias\Acciones;

use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Campanias\Modelos\Campania;
use App\Domain\Campanias\Modelos\CampaniaDestinatario;
use App\Domain\Controles\Modelos\PreferenciaContacto;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Http\Controllers\ControlController;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Arma la lista de una campaña. La vista previa es obligatoria: primero se ve a quién
 * le llegaría y a quién no (y por qué); recién después se envía.
 */
class ArmarCampania
{
    /** Pacientes que cumplen el criterio, con la razón por la que entran. */
    public function candidatos(array $c): Collection
    {
        $zona = config('agendadent.zona_horaria');
        $hoy = now($zona)->startOfDay();
        $razones = [];

        if (! empty($c['meses_sin_venir'])) {
            $limite = $hoy->copy()->subMonths((int) $c['meses_sin_venir'])->utc();
            $filas = DB::table('paciente as p')
                ->where('p.empresa_id', app(\App\Support\Tenancy\ContextoEmpresa::class)->empresaId())->whereNull('p.anonimizado_en')
                ->selectRaw("p.id, GREATEST(
                    (SELECT MAX(inicia_en) FROM cita WHERE cita.paciente_id = p.id AND cita.estado = 'atendida'),
                    (SELECT MAX(ultima_atencion_en) FROM historia_clinica h WHERE h.paciente_id = p.id)) AS ultima")
                ->get()->filter(fn ($f) => $f->ultima && \Illuminate\Support\Carbon::parse($f->ultima)->lt($limite));
            foreach ($filas as $f) {
                $razones[$f->id][] = 'Última visita '.\Illuminate\Support\Carbon::parse($f->ultima)->timezone($zona)->format('d/m/Y');
            }
        }
        if (! empty($c['plan_no_aceptado'])) {
            $ids = DB::table('plan_tratamiento as pt')->join('historia_clinica as h', 'h.id', '=', 'pt.historia_clinica_id')
                ->where('pt.empresa_id', app(\App\Support\Tenancy\ContextoEmpresa::class)->empresaId())->where('pt.estado', 'presentado')
                ->where('pt.creado_en', '>=', $hoy->copy()->subYear()->utc())->distinct()->pluck('h.paciente_id');
            foreach ($ids as $id) {
                $razones[$id][] = 'Presupuesto sin aceptar';
            }
        }
        if (! empty($c['tratamiento_pendiente'])) {
            $ids = DB::table('plan_item as i')->join('plan_tratamiento as pt', 'pt.id', '=', 'i.plan_tratamiento_id')->join('historia_clinica as h', 'h.id', '=', 'pt.historia_clinica_id')
                ->where('i.empresa_id', app(\App\Support\Tenancy\ContextoEmpresa::class)->empresaId())->where('i.estado', 'aceptado')->distinct()->pluck('h.paciente_id');
            foreach ($ids as $id) {
                $razones[$id][] = 'Tratamiento aceptado sin hacer';
            }
        }

        $pacientes = Paciente::whereIn('id', array_keys($razones))->whereNull('anonimizado_en')->orderBy('apellido_paterno')->get();
        if (! empty($c['edad_min']) || ! empty($c['edad_max'])) {
            $pacientes = $pacientes->filter(fn ($p) => $p->edad() >= (int) ($c['edad_min'] ?? 0) && $p->edad() <= (int) ($c['edad_max'] ?? 200));
        }

        return $pacientes->map(fn ($p) => ['paciente' => $p, 'razon' => implode(' · ', array_unique($razones[$p->id]))])->values();
    }

    /** Por qué un paciente no recibiría la campaña, o null si sí la recibe. */
    public function exclusion(Paciente $p, array $conCita): ?string
    {
        if (! PreferenciaContacto::aceptaCampanias($p->id)) {
            return 'sin_consentimiento';
        }
        if (! ControlController::whatsapp($p->telefono)) {
            return 'sin_celular';
        }

        return isset($conCita[$p->id]) ? 'ya_tiene_cita' : null;
    }

    /** Guarda la lista de la vista previa. Mientras es borrador se puede volver a armar. */
    public function armar(Campania $campania): void
    {
        abort_unless($campania->estado === 'borrador', 409, 'La campaña ya se envió.');
        $candidatos = $this->candidatos($campania->criterio);
        $conCita = Cita::whereIn('paciente_id', $candidatos->pluck('paciente.id'))->whereIn('estado', ['programada', 'confirmada'])
            ->where('inicia_en', '>=', now())->pluck('paciente_id')->flip()->all();

        DB::transaction(function () use ($campania, $candidatos, $conCita) {
            $campania->destinatarios()->delete();
            foreach ($candidatos as $c) {
                $motivo = $this->exclusion($c['paciente'], $conCita);
                CampaniaDestinatario::create([
                    'campania_id' => $campania->id, 'paciente_id' => $c['paciente']->id, 'razon' => mb_substr($c['razon'], 0, 120),
                    'estado' => $motivo ? 'excluido' : 'pendiente', 'motivo_exclusion' => $motivo,
                ]);
            }
        });
    }
}
