<?php

namespace App\Domain\Comisiones\Modelos;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\HistoriaClinica\Modelos\Profesional;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Liquidacion extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'liquidacion';

    protected $casts = ['periodo_inicio' => 'date', 'periodo_fin' => 'date', 'pagada_en' => 'datetime', 'monto_total' => 'decimal:2'];

    public const ESTADOS = ['emitida' => 'Por pagar', 'pagada' => 'Pagada', 'anulada' => 'Anulada'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function profesional()
    {
        return $this->belongsTo(Profesional::class);
    }

    public function creadoPor()
    {
        return $this->belongsTo(Usuario::class, 'creado_por_id');
    }

    public function lineas()
    {
        return $this->hasMany(ComisionProfesional::class)->orderBy('id');
    }
}
