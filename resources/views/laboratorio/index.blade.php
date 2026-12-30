@extends('layout')
@section('titulo', 'Laboratorio')

@php use App\Domain\Laboratorio\Modelos\OrdenLaboratorio as O; @endphp

@section('contenido')
    <div class="encabezado">
        <div>
            <h1>Laboratorio dental</h1>
            <div class="sub">Trabajos enviados a laboratorios externos, su estado y lo que cuestan</div>
        </div>
        <a class="boton derecha" href="{{ route('laboratorio.create') }}">Nueva orden</a>
    </div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif

    <div class="cifras">
        <div class="cifra"><span>Órdenes abiertas</span><strong>{{ $conteo['abiertas'] }}</strong></div>
        <div @class(['cifra', 'deuda' => $conteo['atrasadas']])><span>Atrasadas</span><strong>{{ $conteo['atrasadas'] }}</strong></div>
        <div class="cifra"><span>Listas para instalar</span><strong>{{ $conteo['por_instalar'] }}</strong></div>
        <div class="cifra"><span>Por liquidar a laboratorios</span><strong>{{ soles($indicadores->sum('por_liquidar')) }}</strong></div>
    </div>

    <div class="tarjeta">
        <form class="buscador" method="get">
            <div class="segmentado">
                @foreach (['abiertas' => 'Abiertas', 'atrasadas' => 'Atrasadas · '.$conteo['atrasadas'], 'por_instalar' => 'Por instalar · '.$conteo['por_instalar'], 'todas' => 'Todas'] as $v => $t)
                    <button type="submit" name="ver" value="{{ $v }}" @class(['activo' => $ver === $v])>{{ $t }}</button>
                @endforeach
            </div>
        </form>
        @if ($ordenes->isEmpty())
            <div class="vacio">{{ $laboratorios->isEmpty() ? 'Primero registra un laboratorio abajo.' : 'No hay órdenes con ese filtro.' }}</div>
        @else
            <table>
                <thead><tr><th>Orden</th><th>Paciente</th><th>Trabajo</th><th>Laboratorio</th><th>Prometido</th><th>Estado</th><th class="num">Costo</th></tr></thead>
                <tbody>
                @foreach ($ordenes as $o)
                    <tr class="enlace" onclick="location.href='{{ route('laboratorio.show', $o) }}'">
                        <td style="white-space:nowrap"><a class="fila" href="{{ route('laboratorio.show', $o) }}"><strong>{{ $o->numero }}</strong></a>@if ($o->reenvio_de_id)<span class="sub bloque">reenvío</span>@endif</td>
                        <td>{{ $o->paciente->nombreCompleto() }}</td>
                        <td>{{ O::TIPOS[$o->tipo_trabajo] }}@if ($o->piezas_fdi)<span class="sub bloque">piezas {{ $o->piezas_fdi }}</span>@endif</td>
                        <td>{{ $o->laboratorio->razon_social }}</td>
                        <td>{{ $o->prometido_para_el?->format('d/m/Y') ?? '—' }}@if ($o->atrasada())<span class="etiqueta roja">atrasada</span>@endif</td>
                        <td><span class="etiqueta {{ in_array($o->estado, ['recibida', 'probada', 'instalada']) ? 'firmada' : (in_array($o->estado, ['anulada', 'reenviada']) ? 'gris' : '') }}">{{ O::ESTADOS[$o->estado] }}</span></td>
                        <td class="num">{{ $o->costo !== null ? soles($o->costo) : '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="rejilla ancha-derecha separada">
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Cómo cumple cada laboratorio</h2></div>
            @if ($indicadores->isEmpty())
                <div class="vacio">Sin laboratorios todavía.</div>
            @else
                <table>
                    <thead><tr><th>Laboratorio</th><th class="num">Órdenes</th><th class="num">Reprocesos</th><th class="num">Entregas tarde</th><th class="num">Días prom.</th><th class="num">Costo</th><th class="num">Por liquidar</th></tr></thead>
                    <tbody>
                    @foreach ($indicadores as $i)
                        <tr>
                            <td><strong>{{ $i['laboratorio']->razon_social }}</strong><span class="sub bloque">{{ $i['laboratorio']->telefono ?? '' }}{{ $i['laboratorio']->contacto ? ' · '.$i['laboratorio']->contacto : '' }}</span></td>
                            <td class="num">{{ $i['ordenes'] }}</td>
                            <td class="num">{{ $i['reprocesos'] }} %</td>
                            <td class="num">{{ $i['atrasos'] }} %</td>
                            <td class="num">{{ $i['dias'] ?? '—' }}</td>
                            <td class="num">{{ soles($i['costo']) }}</td>
                            <td class="num">{{ soles($i['por_liquidar']) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <p class="datos sub">Por liquidar: trabajos recibidos cuyo costo aún no se registró como gasto.</p>
            @endif
        </div>
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Registrar laboratorio</h2></div>
            <form method="post" action="{{ route('laboratorio.laboratorios.store') }}" class="ficha">
                @csrf
                <div class="campo ancho"><label for="razon_social">Razón social</label><input id="razon_social" name="razon_social" required maxlength="255" value="{{ old('razon_social') }}"></div>
                <div class="campo"><label for="ruc">RUC <span class="opcional">opcional</span></label><input id="ruc" name="ruc" maxlength="11" inputmode="numeric" value="{{ old('ruc') }}"></div>
                <div class="campo"><label for="dias">Días de entrega habituales</label><input id="dias" type="number" name="dias_entrega_promedio" min="1" max="90" value="{{ old('dias_entrega_promedio', 7) }}" required></div>
                <div class="campo"><label for="contacto">Contacto <span class="opcional">opcional</span></label><input id="contacto" name="contacto" maxlength="120" value="{{ old('contacto') }}"></div>
                <div class="campo"><label for="telefono">Teléfono <span class="opcional">opcional</span></label><input id="telefono" name="telefono" maxlength="30" value="{{ old('telefono') }}"></div>
                <div class="acciones"><button class="boton sec">Guardar laboratorio</button></div>
            </form>
        </div>
    </div>
@endsection
