<?php

namespace App\Domain\Gastos\Modelos;

use App\Domain\Acceso\Modelos\Usuario;
use App\Domain\Caja\Modelos\SesionCaja;
use App\Domain\Empresa\Modelos\Sede;
use App\Support\Tenancy\ModeloDeEmpresa;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Gasto extends ModeloDeEmpresa
{
    use HasUuids;

    protected $table = 'gasto';

    protected $casts = ['emitido_el' => 'date', 'pagado_el' => 'date', 'subtotal' => 'decimal:2', 'igv' => 'decimal:2', 'total' => 'decimal:2'];

    public const COMPROBANTES = [
        'factura' => 'Factura', 'boleta' => 'Boleta', 'recibo_honorarios' => 'Recibo por honorarios',
        'nota_credito' => 'Nota de crédito', 'sin_comprobante' => 'Sin comprobante',
    ];

    public const FORMAS_PAGO = ['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia', 'billetera' => 'Yape / Plin'];

    public const ESTADOS = ['registrado' => 'Por pagar', 'pagado' => 'Pagado', 'anulado' => 'Anulado'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function categoria()
    {
        return $this->belongsTo(CategoriaGasto::class, 'categoria_id');
    }

    public function sede()
    {
        return $this->belongsTo(Sede::class);
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class);
    }

    public function sesionCaja()
    {
        return $this->belongsTo(SesionCaja::class);
    }

    public function comprobante(): string
    {
        return self::COMPROBANTES[$this->tipo_comprobante].($this->serie || $this->numero ? ' '.trim($this->serie.'-'.$this->numero, '-') : '');
    }
}
