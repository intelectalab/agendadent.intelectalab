<?php

namespace App\Domain\Periodoncia\Modelos;

use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Periodontograma extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'periodontograma';

    /** Orden clínico de lectura: arcada superior de 18 a 28, inferior de 48 a 38. */
    public const SUPERIOR = [18, 17, 16, 15, 14, 13, 12, 11, 21, 22, 23, 24, 25, 26, 27, 28];

    public const INFERIOR = [48, 47, 46, 45, 44, 43, 42, 41, 31, 32, 33, 34, 35, 36, 37, 38];

    /** Sitios vestibulares y linguales/palatinos, de distal a mesial según el lado. */
    public const VESTIBULAR = ['dv', 'v', 'mv'];

    public const LINGUAL = ['dl', 'l', 'ml'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function atencion()
    {
        return $this->belongsTo(Atencion::class);
    }

    public function previo()
    {
        return $this->belongsTo(self::class, 'periodontograma_previo_id');
    }

    public function piezas()
    {
        return $this->hasMany(PeriodontogramaPieza::class);
    }

    public function mediciones()
    {
        return $this->hasMany(PeriodontogramaMedicion::class);
    }

    /** Sitios en el orden visual: en el lado izquierdo del paciente (2x, 3x) se lee de mesial a distal. */
    public static function sitiosEnPantalla(int $pieza, array $sitios): array
    {
        return in_array(intdiv($pieza, 10), [2, 3], true) ? array_reverse($sitios) : $sitios;
    }

    /** Índices clínicos derivados; no se guardan. */
    public function indices(): array
    {
        $ausentes = $this->piezas->where('ausente', true)->pluck('pieza_fdi')->all();
        $m = $this->mediciones->reject(fn ($x) => in_array($x->pieza_fdi, $ausentes, true));
        $conPs = $m->whereNotNull('profundidad_sondaje');
        $n = max(1, $m->count());

        return [
            'sitios' => $m->count(),
            'sangrado' => $m->count() ? round(100 * $m->where('sangrado', true)->count() / $n) : null,
            'placa' => $m->count() ? round(100 * $m->where('placa', true)->count() / $n) : null,
            'ps_media' => $conPs->count() ? round($conPs->avg('profundidad_sondaje'), 1) : null,
            'nic_media' => $conPs->count() ? round($conPs->avg(fn ($x) => $x->profundidad_sondaje + ($x->recesion ?? 0)), 1) : null,
            'bolsas_4' => $conPs->where('profundidad_sondaje', '>=', 4)->count(),
            'bolsas_6' => $conPs->where('profundidad_sondaje', '>=', 6)->count(),
            'ausentes' => count($ausentes),
        ];
    }
}
