@extends('layout')
@section('titulo', 'Inventario')

@section('contenido')
    @php
        $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.');
        $alertas = $productos->filter(fn ($p) => $p->bajo_minimo || $p->por_vencer || $p->vencido > 0)->count();
    @endphp
    <div class="encabezado">
        <div>
            <h1>Inventario</h1>
            <div class="sub">{{ $sede?->nombre }}{{ $almacen ? ' · '.$almacen->nombre : ' · todos los almacenes' }} · {{ $productos->count() }} productos</div>
        </div>
        <div class="derecha acciones-encabezado">
            <a class="boton sec" href="{{ route('inventario.almacenes') }}">Almacenes</a>
            <a class="boton" href="{{ route('inventario.create') }}">Nuevo producto</a>
        </div>
    </div>

    <div class="cifras">
        <div class="cifra"><span>Productos activos</span><strong>{{ $productos->count() }}</strong></div>
        <div @class(['cifra', 'deuda' => $productos->where('bajo_minimo', true)->count()])><span>Bajo el mínimo</span><strong>{{ $productos->where('bajo_minimo', true)->count() }}</strong></div>
        <div @class(['cifra', 'deuda' => $productos->where('por_vencer', true)->count()])><span>Por vencer ({{ config('agendadent.inventario.dias_alerta_vencimiento') }} días)</span><strong>{{ $productos->where('por_vencer', true)->count() }}</strong></div>
        <div @class(['cifra', 'deuda' => $productos->where('vencido', '>', 0)->count()])><span>Con lotes vencidos</span><strong>{{ $productos->where('vencido', '>', 0)->count() }}</strong></div>
    </div>

    <div class="tarjeta">
        <form class="buscador" method="get">
            <input type="search" name="buscar" value="{{ $buscar }}" placeholder="Buscar por nombre o código">
            @if ($almacenes->count() > 1)
                <select name="almacen" onchange="this.form.submit()" aria-label="Almacén">
                    <option value="">Toda la sede</option>
                    @foreach ($almacenes as $a)<option value="{{ $a->uuid }}" @selected($almacen?->id === $a->id)>{{ $a->nombre }}</option>@endforeach
                </select>
            @endif
            <div class="segmentado">
                <button type="submit" name="ver" value="" @class(['activo' => $filtro !== 'alertas'])>Todos</button>
                <button type="submit" name="ver" value="alertas" @class(['activo' => $filtro === 'alertas'])>Con alertas · {{ $alertas }}</button>
            </div>
        </form>
        @if ($lista->isEmpty())
            <div class="vacio">{{ $productos->isEmpty() ? 'Aún no hay productos. Crea el primero.' : 'Nada que mostrar con ese filtro.' }}</div>
        @else
            <table>
                <thead><tr><th>Producto</th><th class="num">Stock</th><th class="num">Mínimo</th><th>Próximo vencimiento</th><th>Avisos</th></tr></thead>
                <tbody>
                @foreach ($lista as $p)
                    <tr class="enlace" onclick="location.href='{{ route('inventario.show', $p) }}'">
                        <td><a class="fila" href="{{ route('inventario.show', $p) }}"><strong>{{ $p->nombre }}</strong></a><span class="sub bloque">{{ $p->codigo ? $p->codigo.' · ' : '' }}{{ \App\Domain\Inventario\Modelos\Producto::UNIDADES[$p->unidad_medida] }}{{ $p->controlado ? ' · controlado' : '' }}</span></td>
                        <td class="num mono"><strong>{{ $n($p->stock) }}</strong></td>
                        <td class="num mono">{{ $n($p->stock_minimo) }}</td>
                        <td class="mono">{{ $p->proximo_vencimiento ? \Illuminate\Support\Carbon::parse($p->proximo_vencimiento)->format('d/m/Y') : '—' }}</td>
                        <td class="avisos-inv">
                            @if ($p->bajo_minimo)<span class="etiqueta borrador">Bajo mínimo</span>@endif
                            @if ($p->por_vencer)<span class="etiqueta naranja">Por vencer</span>@endif
                            @if ($p->vencido > 0)<span class="etiqueta rojo">{{ $n($p->vencido) }} vencido</span>@endif
                            @if (! $p->bajo_minimo && ! $p->por_vencer && $p->vencido <= 0)<span class="etiqueta firmada">OK</span>@endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
