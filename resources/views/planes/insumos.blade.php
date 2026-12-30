@extends('layout')
@section('titulo', 'Insumos usados')

@php $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.'); @endphp

@section('contenido')
    <div class="migas"><a href="{{ route('planes.show', $plan) }}">{{ $plan->titulo }}</a> › Insumos usados</div>
    <div class="encabezado">
        <div>
            <h1>Insumos de {{ $item->servicio->nombre }}</h1>
            <div class="sub">{{ $item->pieza_fdi ? 'Pieza '.$item->pieza_fdi.' · ' : '' }}{{ $item->cantidad > 1 ? $item->cantidad.' veces · ' : '' }}ajusta lo que realmente se usó</div>
        </div>
    </div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif

    <div class="tarjeta">
        @if ($item->insumos_registrados_en)
            <div class="vacio">Los insumos de este tratamiento ya se descontaron el {{ hora_local($item->insumos_registrados_en, 'd/m/Y H:i') }}.</div>
        @elseif ($receta->isEmpty())
            <div class="vacio">Este procedimiento no tiene receta de insumos.</div>
        @else
            <form method="post" action="{{ route('planes.items.insumos.registrar', [$plan, $item->id]) }}">
                @csrf
                <div class="ficha linea-form" style="border-top:0">
                    <div class="campo"><label for="almacen">Se descuenta de</label>
                        <select id="almacen" name="almacen">@foreach ($almacenes as $a)<option value="{{ $a->uuid }}" @selected($a->id === $sugerido)>{{ $a->nombre }}</option>@endforeach</select>
                    </div>
                </div>
                <table class="receta">
                    <thead><tr><th>Insumo</th><th class="num">Sugerido</th><th class="num">Usado</th><th class="num">Stock en el almacén sugerido</th></tr></thead>
                    <tbody>
                    @foreach ($receta as $r)
                        @php $sug = (float) $r->cantidad * $item->cantidad; $hay = (float) ($stock[$r->producto_id][$sugerido] ?? 0); @endphp
                        <tr>
                            <td>{{ $r->producto->nombre }} @if ($r->obligatorio)<span class="etiqueta">Obligatorio</span>@endif</td>
                            <td class="num mono">{{ $n($sug) }}</td>
                            <td class="num"><input class="mono num" type="number" step="0.01" min="0" name="cantidades[{{ $r->producto->uuid }}]" value="{{ old('cantidades.'.$r->producto->uuid, $n($sug)) }}"></td>
                            <td @class(['num mono', 'negativo' => $hay < $sug])>{{ $n($hay) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <div class="acciones datos">
                    <button class="boton">Descontar del inventario</button>
                    <a class="boton sec" href="{{ route('planes.show', $plan) }}">Ahora no</a>
                </div>
            </form>
        @endif
    </div>
@endsection
