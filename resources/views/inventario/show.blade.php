@extends('layout')
@section('titulo', $producto->nombre)

@section('contenido')
    @php
        use App\Domain\Inventario\Modelos\MovimientoInventario;
        $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.');
        $unidad = mb_strtolower(\App\Domain\Inventario\Modelos\Producto::UNIDADES[$producto->unidad_medida]);
    @endphp
    <div class="migas"><a href="{{ route('inventario.index') }}">Inventario</a> / {{ $producto->nombre }}</div>
    <div class="encabezado">
        <div>
            <h1>{{ $producto->nombre }}</h1>
            <div class="sub">{{ $sede?->nombre }} · {{ $unidad }}{{ $producto->codigo ? ' · '.$producto->codigo : '' }}{{ $producto->controlado ? ' · controlado' : '' }}{{ $producto->activo ? '' : ' · inactivo' }}</div>
        </div>
        <a class="boton sec derecha" href="{{ route('inventario.edit', $producto) }}">Editar</a>
    </div>

    <div class="cifras">
        <div @class(['cifra', 'deuda' => $resumen?->bajo_minimo])><span>Stock disponible</span><strong>{{ $n($resumen->stock ?? 0) }}</strong>@if ($resumen?->bajo_minimo)<small class="variacion sube">Bajo el mínimo de {{ $n($producto->stock_minimo) }}</small>@endif</div>
        <div class="cifra"><span>Mínimo</span><strong>{{ $n($producto->stock_minimo) }}</strong></div>
        <div @class(['cifra', 'deuda' => ($resumen->vencido ?? 0) > 0])><span>Vencido sin descartar</span><strong>{{ $n($resumen->vencido ?? 0) }}</strong></div>
    </div>

    <div class="rejilla odonto-abajo">
        <div class="columna">
            <div class="tarjeta">
                <div class="titulo-tarjeta"><h2>Lotes</h2></div>
                @if ($lotes->isEmpty())
                    <div class="vacio chico">Sin lotes todavía. Registra un ingreso.</div>
                @else
                    <table>
                        <thead><tr><th>Lote</th><th>Almacén</th><th>Vence</th><th class="num">Disponible</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($lotes as $l)
                            @php $ev = $l->estadoVencimiento(); @endphp
                            <tr @class(['agotado' => (float) $l->cantidad_disponible == 0])>
                                <td class="mono">{{ $l->numero_lote ?: 'Sin lote' }}</td>
                                <td>{{ $l->almacen->nombre }}</td>
                                <td class="mono">{{ $l->vence_el?->format('d/m/Y') ?? '—' }}
                                    @if ($ev === 'vencido')<span class="etiqueta rojo">Vencido</span>@elseif ($ev === 'por_vencer')<span class="etiqueta naranja">Por vencer</span>@endif
                                </td>
                                <td class="num mono"><strong>{{ $n($l->cantidad_disponible) }}</strong></td>
                                <td class="derecha">
                                    @if (true)
                                        <details class="anular mover-lote"><summary class="boton sec chico">Mover</summary>
                                            <form method="post" action="{{ route('inventario.movimiento', $l) }}">
                                                @csrf
                                                <select name="tipo">
                                                    <option value="salida">Salida</option>
                                                    <option value="merma" @selected($ev === 'vencido')>Merma / descarte</option>
                                                    <option value="ajuste">Ajuste (+/−)</option>
                                                </select>
                                                <input name="cantidad" type="number" step="0.01" placeholder="Cantidad" required>
                                                <input name="motivo" maxlength="255" placeholder="Motivo">
                                                <button class="boton chico">Registrar</button>
                                            </form>
                                            @if ($almacenes->count() > 1 && (float) $l->cantidad_disponible > 0)
                                                <form method="post" action="{{ route('inventario.transferir', $l) }}">
                                                    @csrf
                                                    <select name="destino" aria-label="Destino">@foreach ($almacenes->where('id', '!=', $l->almacen_id) as $a)<option value="{{ $a->uuid }}">A {{ $a->nombre }}</option>@endforeach</select>
                                                    <input name="cantidad" type="number" step="0.01" min="0.01" max="{{ (float) $l->cantidad_disponible }}" placeholder="Cantidad" required>
                                                    <button class="boton sec chico">Transferir</button>
                                                </form>
                                            @endif
                                        </details>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </div>

            <div class="tarjeta" style="margin-top:20px">
                <div class="titulo-tarjeta"><h2>Movimientos</h2><span class="sub derecha">Últimos 50</span></div>
                @if ($movimientos->isEmpty())
                    <div class="vacio chico">Sin movimientos.</div>
                @else
                    <table>
                        <thead><tr><th>Fecha</th><th>Tipo</th><th>Lote</th><th class="num">Cantidad</th><th>Detalle</th></tr></thead>
                        <tbody>
                        @foreach ($movimientos as $m)
                            <tr>
                                <td class="mono">{{ hora_local($m->creado_en, 'd/m H:i') }}</td>
                                <td><span class="etiqueta {{ ['ingreso' => 'firmada', 'salida' => 'gris', 'ajuste' => 'borrador', 'merma' => 'rojo', 'transferencia' => ''][$m->tipo] }}">{{ MovimientoInventario::TIPOS[$m->tipo] }}</span></td>
                                <td class="mono">{{ $m->lote->numero_lote ?: '—' }}</td>
                                @if ($m->tipo === 'transferencia')
                                    <td class="num mono">{{ $n($m->cantidad) }}</td>
                                    <td class="sub">{{ $m->almacenOrigen->nombre }} → {{ $m->almacenDestino->nombre }}{{ $m->motivo ? ' · '.$m->motivo : '' }} · {{ $m->usuario->nombre }}</td>
                                @else
                                    <td @class(['num mono', 'positivo' => $m->efecto() > 0, 'negativo' => $m->efecto() < 0])>{{ $m->efecto() > 0 ? '+' : '−' }}{{ $n(abs($m->efecto())) }}</td>
                                    <td class="sub">{{ $m->motivo ?: '—' }} · {{ $m->usuario->nombre }}</td>
                                @endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>

        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Registrar ingreso</h2></div>
            <form class="ficha una-columna" method="post" action="{{ route('inventario.ingreso', $producto) }}" novalidate>
                @csrf
                <div @class(['campo', 'invalido' => $errors->has('numero_lote')])>
                    <label for="numero_lote">Número de lote @unless ($producto->controlado)<span class="opcional">opcional</span>@endunless</label>
                    <input id="numero_lote" name="numero_lote" value="{{ old('numero_lote') }}" maxlength="40">
                    @error('numero_lote')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div class="campo">
                    <label for="vence_el">Vence el @unless ($producto->controlado)<span class="opcional">opcional</span>@endunless</label>
                    <input id="vence_el" name="vence_el" type="date" value="{{ old('vence_el') }}">
                </div>
                <div @class(['campo', 'invalido' => $errors->has('cantidad')])>
                    <label for="cantidad">Cantidad ({{ $unidad }})</label>
                    <input id="cantidad" name="cantidad" type="number" step="0.01" min="0" value="{{ old('cantidad') }}" required>
                    @error('cantidad')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div class="campo">
                    <label for="costo_unitario">Costo por {{ mb_strtolower($unidad) }} <span class="opcional">para el margen</span></label>
                    <input id="costo_unitario" name="costo_unitario" type="number" step="0.0001" min="0" value="{{ old('costo_unitario') }}">
                </div>
                <div class="campo">
                    <label for="motivo-ingreso">Nota <span class="opcional">opcional</span></label>
                    <input id="motivo-ingreso" name="motivo" maxlength="255" placeholder="Proveedor, factura…">
                </div>
                @if ($almacenes->count() > 1)
                    <div class="campo">
                        <label for="almacen-ingreso">Entra a</label>
                        <select id="almacen-ingreso" name="almacen">@foreach ($almacenes as $a)<option value="{{ $a->uuid }}">{{ $a->nombre }}</option>@endforeach</select>
                    </div>
                @endif
                <div class="acciones"><button class="boton" type="submit">Registrar ingreso</button></div>
            </form>
            @if ($almacenes->count() > 1)
                <div class="titulo-tarjeta separador-tarjeta"><h2>Mínimo por almacén</h2></div>
                <form class="ficha una-columna" method="post" action="{{ route('inventario.minimos', $producto) }}">
                    @csrf
                    @foreach ($almacenes as $a)
                        <div class="campo"><label for="min-{{ $a->id }}">{{ $a->nombre }}</label><input id="min-{{ $a->id }}" name="minimos[{{ $a->uuid }}]" type="number" step="0.01" min="0" value="{{ isset($minimos[$a->id]) ? (float) $minimos[$a->id] : '' }}" placeholder="Sin mínimo"></div>
                    @endforeach
                    <div class="acciones"><button class="boton sec" type="submit">Guardar mínimos</button></div>
                </form>
            @endif
        </div>
    </div>
@endsection
