@extends('layout')
@section('titulo', 'Insumos · '.$servicio->nombre)

@php $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.'); @endphp

@section('contenido')
    <div class="migas"><a href="{{ route('servicios.index') }}">Servicios y precios</a> › Insumos</div>
    <div class="encabezado">
        <div>
            <h1>{{ $servicio->nombre }}</h1>
            <div class="sub">Lo que se gasta cada vez que se hace este procedimiento</div>
        </div>
    </div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif

    <div class="rejilla ancha-derecha separada">
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Receta de insumos</h2></div>
            @if ($receta->isEmpty())
                <div class="vacio">Sin insumos. Al marcar este procedimiento como hecho no se descontará nada del inventario.</div>
            @else
                <table>
                    <thead><tr><th>Insumo</th><th class="num">Cantidad</th><th></th><th></th></tr></thead>
                    <tbody>
                    @foreach ($receta as $r)
                        <tr>
                            <td>{{ $r->producto->nombre }}</td>
                            <td class="num mono">{{ $n($r->cantidad) }} {{ \App\Domain\Inventario\Modelos\Producto::UNIDADES[$r->producto->unidad_medida] ?? '' }}</td>
                            <td>@if ($r->obligatorio)<span class="etiqueta">Obligatorio</span>@endif</td>
                            <td class="num"><form method="post" action="{{ route('servicios.insumos.destroy', [$servicio, $r->id]) }}">@csrf @method('delete')<button class="boton sec chico">Quitar</button></form></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <p class="datos sub">Al marcar el procedimiento como hecho, estas cantidades se proponen para confirmar desde el almacén del gabinete. El profesional puede ajustarlas, porque el consumo real varía.</p>
            @endif
        </div>
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Agregar insumo</h2></div>
            @if ($productos->isEmpty())
                <div class="vacio">Primero registra productos en el inventario.</div>
            @else
                <form method="post" action="{{ route('servicios.insumos.store', $servicio) }}" class="ficha una-columna">
                    @csrf
                    <div class="campo"><label for="producto">Insumo</label><select id="producto" name="producto">@foreach ($productos as $p)<option value="{{ $p->uuid }}">{{ $p->nombre }}</option>@endforeach</select></div>
                    <div class="campo"><label for="cantidad">Cantidad por procedimiento</label><input id="cantidad" name="cantidad" type="number" step="0.01" min="0.01" required></div>
                    <label class="casilla"><input type="checkbox" name="obligatorio" value="1" checked> Obligatorio (no se puede confirmar en cero)</label>
                    <div class="acciones"><button class="boton sec">Agregar</button></div>
                </form>
            @endif
        </div>
    </div>
@endsection
