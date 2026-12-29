<?php

namespace App\Domain\Cobranza\Modelos;

use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PagoAplicacion extends ModeloDeEmpresa
{
    protected $table = 'pago_aplicacion';

    protected $casts = ['monto' => 'decimal:2'];

    public function pago(): BelongsTo
    {
        return $this->belongsTo(Pago::class);
    }

    public function cuota(): BelongsTo
    {
        return $this->belongsTo(Cuota::class);
    }
}
