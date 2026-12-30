@extends('layout')
@section('titulo', 'Almacenes')

@php use App\Domain\Inventario\Modelos\Almacen; @endphp

@section('contenido')
    <div class="migas"><a href="{{ route('inventario.index') }}">Inventario</a> › Almacenes</div>
    <div class="encabezado">
        <div>
            <h1>Almacenes de {{ $sede->nombre }}</h1>
            <div class="sub">El stock de la bodega y el del gabinete se cuentan por separado y se mueven con transferencias</div>
        </div>
    </div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif

    <div class="rejilla ancha-derecha separada">
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Almacenes</h2></div>
            <table>
                <thead><tr><th>Almacén</th><th>Tipo</th><th>Responsable</th><th class="num">Lotes con stock</th></tr></thead>
                <tbody>
                @foreach ($almacenes as $a)
                    <tr>
                        <td><a href="{{ route('inventario.index', ['almacen' => $a->uuid]) }}"><strong>{{ $a->nombre }}</strong></a></td>
                        <td>{{ Almacen::TIPOS[$a->tipo] }}</td>
                        <td>{{ $a->responsable?->nombre ?? '—' }}</td>
                        <td class="num">{{ $a->lotes_con_stock }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Nuevo almacén</h2></div>
            <form method="post" action="{{ route('inventario.almacenes.store') }}" class="ficha una-columna">
                @csrf
                <div class="campo"><label for="nombre">Nombre</label><input id="nombre" name="nombre" maxlength="80" required placeholder="Gabinete 1" value="{{ old('nombre') }}"></div>
                <div class="campo"><label for="tipo">Tipo</label><select id="tipo" name="tipo"><option value="gabinete">Gabinete</option><option value="esterilizacion">Esterilización</option><option value="laboratorio">Laboratorio</option></select></div>
                <div class="campo"><label for="responsable">Responsable <span class="opcional">opcional</span></label><select id="responsable" name="responsable"><option value="">Sin responsable</option>@foreach ($usuarios as $us)<option value="{{ $us->id }}">{{ $us->nombre }}</option>@endforeach</select></div>
                <div class="acciones"><button class="boton sec">Crear almacén</button></div>
            </form>
        </div>
    </div>

    @if ($sillones->isNotEmpty())
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>De dónde sale el insumo de cada sillón</h2></div>
            <form method="post" action="{{ route('inventario.almacenes.sillones') }}">
                @csrf
                <table>
                    <thead><tr><th>Sillón</th><th>Almacén que usa</th></tr></thead>
                    <tbody>
                    @foreach ($sillones as $si)
                        <tr>
                            <td>{{ $si->nombre }}</td>
                            <td><select name="sillones[{{ $si->id }}]"><option value="">Almacén central</option>@foreach ($almacenes->where('tipo', 'gabinete') as $a)<option value="{{ $a->uuid }}" @selected($si->almacen_id === $a->id)>{{ $a->nombre }}</option>@endforeach</select></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <p class="datos sub">Al marcar un procedimiento como hecho, sus insumos se proponen desde el almacén del sillón donde se atendió.</p>
                <div class="acciones datos"><button class="boton sec">Guardar</button></div>
            </form>
        </div>
    @endif
@endsection
