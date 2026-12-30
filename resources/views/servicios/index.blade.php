@extends('layout')
@section('titulo', 'Servicios y precios')

@section('contenido')
    <div class="encabezado">
        <div>
            <h1>Servicios y precios</h1>
            <div class="sub">Catálogo de procedimientos con su precio de lista y su afectación al IGV</div>
        </div>
        <div class="derecha botones">
            @if (auth()->user()->tienePermiso('gestionar_plantillas'))<a href="{{ route('plantillas.index') }}" class="boton sec">Textos de consentimiento</a>@endif
            <a href="{{ route('servicios.create') }}" class="boton">Nuevo servicio</a>
        </div>
    </div>

    <div class="tarjeta">
        <form class="buscador" method="get">
            <input type="search" name="buscar" value="{{ $buscar }}" placeholder="Buscar por nombre o código" aria-label="Buscar servicio">
            <button class="boton sec" type="submit">Buscar</button>
        </form>
        @if ($servicios->isEmpty())
            <div class="vacio">{{ $buscar !== '' ? "No hay servicios que coincidan con «{$buscar}»." : 'Aún no hay servicios. Crea el primero para armar planes de tratamiento.' }}</div>
        @else
            <table>
                <thead><tr><th>Código</th><th>Servicio</th><th class="num">Precio de lista</th><th>IGV</th><th class="ocultar-movil">Pieza</th><th></th></tr></thead>
                <tbody>
                @foreach ($servicios as $s)
                    <tr @class(['inactivo' => ! $s->activo])>
                        <td class="mono">{{ $s->codigo }}</td>
                        <td>{{ $s->nombre }} @unless ($s->activo)<span class="etiqueta gris">Inactivo</span>@endunless</td>
                        <td class="num mono">{{ soles($s->precio_lista) }}</td>
                        <td>{{ $s->nombreAfectacion() }}</td>
                        <td class="ocultar-movil">{{ $s->requiere_pieza ? 'Requiere pieza' : '' }}</td>
                        <td class="num" style="white-space:nowrap"><a href="{{ route('servicios.insumos', $s) }}">Insumos</a> · <a href="{{ route('servicios.edit', $s) }}">Editar</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
