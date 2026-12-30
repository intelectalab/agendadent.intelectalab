@extends('layout')
@section('titulo', 'Esterilización')

@php use App\Domain\Esterilizacion\Modelos\Ciclo as C; use App\Domain\Esterilizacion\Modelos\DocumentoRegulatorio as D; $z = config('agendadent.zona_horaria'); @endphp

@section('contenido')
    <div class="encabezado">
        <div>
            <h1>Esterilización</h1>
            <div class="sub">Bitácora de ciclos, controles, equipos y documentos que vencen</div>
        </div>
        <div class="derecha botones">
            <a class="boton sec" href="{{ route('esterilizacion.trazabilidad') }}">Trazabilidad</a>
            <a class="boton sec" href="{{ route('esterilizacion.documentos') }}">Documentos</a>
            @if ($equipos->where('activo', true)->isNotEmpty())<a class="boton" href="{{ route('esterilizacion.ciclos.create') }}">Registrar ciclo</a>@endif
        </div>
    </div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif

    @if ($alertas->isNotEmpty() || $docAlertas->isNotEmpty())
        <div class="tarjeta alertas-equipo">
            @foreach ($alertas as [$e, $a])<div class="aviso-linea"><span class="punto {{ str_contains($a, 'por vencer') ? 'atento' : 'alerta' }}"></span><a href="{{ route('esterilizacion.equipo', $e) }}"><strong>{{ $e->nombre }}</strong></a> · {{ $a }}</div>@endforeach
            @foreach ($docAlertas as $d)<div class="aviso-linea"><span class="punto {{ $d->estado() === 'vencido' ? 'alerta' : 'atento' }}"></span><a href="{{ route('esterilizacion.documentos') }}"><strong>{{ D::TIPOS[$d->tipo] }}</strong></a>{{ $d->profesional ? ' de '.$d->profesional->nombres.' '.$d->profesional->apellidos : '' }} · {{ $d->estado() === 'vencido' ? 'venció' : 'vence' }} el {{ $d->vence_el->format('d/m/Y') }}</div>@endforeach
        </div>
    @endif

    <div class="cifras">
        <div class="cifra"><span>Paquetes listos para usar</span><strong>{{ $cifras['disponibles'] }}</strong></div>
        <div @class(['cifra', 'deuda' => $cifras['por_caducar']])><span>Caducan en 7 días</span><strong>{{ $cifras['por_caducar'] }}</strong></div>
        <div @class(['cifra', 'deuda' => $cifras['caducados']])><span>Caducados sin usar</span><strong>{{ $cifras['caducados'] }}</strong></div>
        <div class="cifra"><span>Ciclos este mes</span><strong>{{ $cifras['ciclos_mes'] }}</strong></div>
    </div>

    <div class="rejilla ancha-derecha">
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Últimos ciclos</h2></div>
            @if ($ciclos->isEmpty())
                <div class="vacio">Aún no hay ciclos registrados.</div>
            @else
                <table>
                    <thead><tr><th>Ciclo</th><th>Fecha</th><th>Programa</th><th class="num">Paquetes</th><th>Responsable</th><th>Resultado</th></tr></thead>
                    <tbody>
                    @foreach ($ciclos as $c)
                        <tr class="enlace" onclick="location.href='{{ route('esterilizacion.ciclo', $c) }}'">
                            <td style="white-space:nowrap"><a class="fila" href="{{ route('esterilizacion.ciclo', $c) }}"><strong>N.º {{ $c->numero_ciclo }}</strong></a><span class="sub bloque">{{ $c->equipo->nombre }}</span></td>
                            <td>{{ $c->inicio_en->timezone($z)->format('d/m/Y H:i') }}</td>
                            <td>{{ $c->programa }}@if ($c->tipo_instrumental)<span class="sub bloque">{{ $c->tipo_instrumental }}</span>@endif</td>
                            <td class="num">{{ $c->paquetes_count }}</td>
                            <td>{{ $c->responsable->nombre }}</td>
                            <td><span class="etiqueta {{ ['conforme' => 'firmada', 'no_conforme' => 'roja', 'anulado' => 'gris'][$c->resultado] }}">{{ C::RESULTADOS[$c->resultado] }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
        <div>
            <div class="tarjeta">
                <div class="titulo-tarjeta"><h2>Equipos</h2></div>
                @forelse ($equipos as $e)
                    <a class="asunto enlace-bloque" href="{{ route('esterilizacion.equipo', $e) }}">
                        <div><strong>{{ $e->nombre }}</strong> <span class="sub bloque">{{ trim($e->marca.' '.$e->modelo) ?: 'Autoclave' }}{{ $e->clase ? ' · clase '.$e->clase : '' }} · calibración {{ $e->proxima_calibracion_en?->format('d/m/Y') ?? 'sin fecha' }}</span></div>
                        @if ($e->alertas())<span class="etiqueta roja">{{ count($e->alertas()) }}</span>@endif
                    </a>
                @empty
                    <div class="vacio">Registra tu primer autoclave.</div>
                @endforelse
            </div>
            <details class="tarjeta separada" @if ($equipos->isEmpty()) open @endif>
                <summary class="titulo-tarjeta"><h2>Registrar equipo</h2></summary>
                <form method="post" action="{{ route('esterilizacion.equipos.store') }}" class="ficha">
                    @csrf
                    <div class="campo ancho"><label for="nombre">Nombre</label><input id="nombre" name="nombre" required maxlength="80" placeholder="Autoclave 1"></div>
                    <div class="campo"><label for="marca">Marca</label><input id="marca" name="marca" maxlength="60"></div>
                    <div class="campo"><label for="modelo">Modelo</label><input id="modelo" name="modelo" maxlength="60"></div>
                    <div class="campo"><label for="serie">Serie</label><input id="serie" name="serie" maxlength="60"></div>
                    <div class="campo"><label for="clase">Clase</label><select id="clase" name="clase"><option value="">—</option><option>B</option><option>N</option><option>S</option></select></div>
                    <div class="campo"><label for="ult">Última calibración</label><input id="ult" type="date" name="ultima_calibracion_en"></div>
                    <div class="campo"><label for="prox">Próxima calibración</label><input id="prox" type="date" name="proxima_calibracion_en"></div>
                    <div class="campo ancho"><label for="frec">Control biológico cada (días) <span class="opcional">según tu protocolo</span></label><input id="frec" type="number" min="1" max="365" name="frecuencia_biologico_dias"></div>
                    <div class="acciones"><button class="boton sec">Guardar equipo</button></div>
                </form>
            </details>
        </div>
    </div>
@endsection
