<?php

namespace App\Domain\Controles\Modelos;

use App\Domain\Catalogos\Modelos\Servicio;
use App\Support\Tenancy\ModeloDeEmpresa;

class ReglaControl extends ModeloDeEmpresa
{
    protected $table = 'regla_control';

    protected $casts = ['activa' => 'boolean'];

    public const CANALES = ['whatsapp' => 'WhatsApp', 'correo' => 'Correo', 'ambos' => 'WhatsApp y correo'];

    public function servicio()
    {
        return $this->belongsTo(Servicio::class);
    }

    /** La regla general de la clínica; se crea con el valor de config la primera vez. */
    public static function general(): self
    {
        return static::whereNull('servicio_id')->first()
            ?? static::create(['servicio_id' => null, 'meses_hasta_control' => config('agendadent.controles.meses_defecto'), 'dias_antelacion' => config('agendadent.controles.dias_antelacion')]);
    }

    /** La regla que aplica al servicio (o la general si el servicio no tiene una activa). */
    public static function para(?int $servicioId): self
    {
        return ($servicioId ? static::where('servicio_id', $servicioId)->where('activa', true)->first() : null) ?? static::general();
    }
}
