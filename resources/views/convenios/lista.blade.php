@extends('layout')
@section('titulo', $lista->nombre)

@section('contenido')
    <div class="migas"><a href="{{ route('convenios.index') }}">Aranceles y convenios</a> › {{ $lista->nombre }}</div>
    <div class="encabezado">
        <div>
            <h1>{{ $lista->nombre }}</h1>
            <div class="sub">{{ \App\Domain\Convenios\Modelos\ListaPrecio::TIPOS[$lista->tipo] }} · desde {{ $lista->vigente_desde->format('d/m/Y') }}{{ $lista->vigente_hasta ? ' hasta '.$lista->vigente_hasta->format('d/m/Y') : '' }}</div>
        </div>
    </div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif

    <div class="tarjeta">
        <form method="post" action="{{ route('convenios.precios', $lista) }}">
            @csrf @method('put')
            <table>
                <thead><tr><th>Procedimiento</th><th class="num">Precio de catálogo</th><th class="num">Precio en esta lista</th><th class="num">Descuento máx. %</th></tr></thead>
                <tbody>
                @foreach ($servicios as $s)
                    @php $it = $items[$s->id] ?? null; @endphp
                    <tr>
                        <td>{{ $s->nombre }}<span class="sub bloque mono">{{ $s->codigo }}</span></td>
                        <td class="num mono">{{ soles($s->precio_lista) }}</td>
                        <td class="num"><input class="mono num" style="width:120px" type="number" step="0.01" min="0" name="precios[{{ $s->uuid }}][precio]" value="{{ old("precios.{$s->uuid}.precio", $it?->precio) }}" placeholder="No incluido"></td>
                        <td class="num"><input class="mono num" style="width:90px" type="number" step="0.5" min="0" max="100" name="precios[{{ $s->uuid }}][descuento]" value="{{ old("precios.{$s->uuid}.descuento", $it ? (float) $it->descuento_max_porcentaje : '') }}" placeholder="0"></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p class="datos sub">Deja el precio vacío si el procedimiento no está cubierto por esta lista: se usará el particular. El descuento máximo es lo más que se puede rebajar en un plan sobre el precio de la lista.</p>
            <div class="acciones datos"><button class="boton">Guardar precios</button></div>
        </form>
    </div>
@endsection
