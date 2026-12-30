<?php

namespace App\Domain\Laboratorio\Modelos;

use App\Domain\Cobranza\Modelos\PlanItem;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class OrdenLaboratorio extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'orden_laboratorio';

    protected $casts = ['enviado_el' => 'date', 'prometido_para_el' => 'date', 'recibido_el' => 'date', 'instalado_el' => 'date', 'costo' => 'decimal:2'];

    public const TIPOS = [
        'corona_metal_porcelana' => 'Corona metal-porcelana', 'corona_zirconio' => 'Corona de zirconio', 'corona_emax' => 'Corona e.max',
        'incrustacion' => 'Incrustación', 'carilla' => 'Carilla', 'protesis_total' => 'Prótesis total', 'protesis_parcial_removible' => 'Prótesis parcial removible',
        'protesis_flexible' => 'Prótesis flexible', 'ferula_descarga' => 'Férula de descarga', 'guarda_oclusal' => 'Guarda oclusal',
        'aparato_ortodoncia' => 'Aparato de ortodoncia', 'modelo_estudio' => 'Modelo de estudio', 'otro' => 'Otro',
    ];

    public const ESTADOS = ['borrador' => 'Borrador', 'enviada' => 'Enviada', 'en_proceso' => 'En proceso', 'recibida' => 'Recibida', 'probada' => 'Probada', 'instalada' => 'Instalada', 'reenviada' => 'Reenviada', 'anulada' => 'Anulada'];

    /** Transiciones permitidas: de dónde a dónde puede avanzar una orden. */
    public const TRANSICIONES = [
        'borrador' => ['enviada', 'anulada'],
        'enviada' => ['en_proceso', 'recibida', 'anulada'],
        'en_proceso' => ['recibida', 'anulada'],
        'recibida' => ['probada', 'instalada', 'reenviada'],
        'probada' => ['instalada', 'reenviada'],
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function laboratorio()
    {
        return $this->belongsTo(Laboratorio::class);
    }

    public function paciente()
    {
        return $this->belongsTo(Paciente::class);
    }

    public function planItem()
    {
        return $this->belongsTo(PlanItem::class);
    }

    public function eventos()
    {
        return $this->hasMany(OrdenLaboratorioEvento::class, 'orden_id')->orderBy('id');
    }

    public function reenvioDe()
    {
        return $this->belongsTo(self::class, 'reenvio_de_id');
    }

    public function atrasada(): bool
    {
        return in_array($this->estado, ['enviada', 'en_proceso'], true) && $this->prometido_para_el && $this->prometido_para_el->lt(now()->startOfDay());
    }

    /** Lo que deja el tratamiento después del laboratorio, si la orden está ligada a un ítem del plan. */
    public function margen(): ?float
    {
        return $this->planItem && $this->costo !== null ? round($this->planItem->subtotal() - (float) $this->costo, 2) : null;
    }
}
