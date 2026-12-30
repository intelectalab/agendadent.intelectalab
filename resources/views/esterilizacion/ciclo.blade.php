@extends('layout')
@section('titulo', 'Ciclo '.$ciclo->numero_ciclo)

@php use App\Domain\Esterilizacion\Modelos\Ciclo as C; use App\Domain\Esterilizacion\Modelos\Paquete as P; use App\Domain\Esterilizacion\Modelos\ControlEsterilizacion as K; $z = config('agendadent.zona_horaria'); @endphp

@section('contenido')
    <div class="migas"><a href="{{ route('esterilizacion.index') }}">Esterilización</a> / <a href="{{ route('esterilizacion.equipo', $ciclo->equipo) }}">{{ $ciclo->equipo->nombre }}</a> / Ciclo {{ $ciclo->numero_ciclo }}</div>
    <div class="encabezado">
        <div>
            <h1>Ciclo N.º {{ $ciclo->numero_ciclo }} · {{ $ciclo->programa }}</h1>
            <div class="sub">{{ $ciclo->equipo->nombre }} · {{ $ciclo->inicio_en->timezone($z)->format('d/m/Y H:i') }}{{ $ciclo->fin_en ? ' a '.$ciclo->fin_en->timezone($z)->format('H:i') : '' }} · responsable {{ $ciclo->responsable->nombre }}</div>
        </div>
        <div class="derecha botones">
            @if ($ciclo->resultado === 'conforme' && $ciclo->paquetes->isNotEmpty())<a class="boton sec" target="_blank" href="{{ route('esterilizacion.etiquetas', $ciclo) }}">Imprimir etiquetas</a>@endif
            <span class="etiqueta {{ ['conforme' => 'firmada', 'no_conforme' => 'roja', 'anulado' => 'gris'][$ciclo->resultado] }}">{{ C::RESULTADOS[$ciclo->resultado] }}</span>
        </div>
    </div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif
    @if ($ciclo->resultado === 'anulado')<div class="error-caja">Anulado por {{ $ciclo->anuladoPor?->nombre }}: {{ $ciclo->motivo_anulacion }}</div>@endif

    <div class="cifras">
        <div class="cifra"><span>Temperatura</span><strong>{{ $ciclo->temperatura !== null ? $ciclo->temperatura.' °C' : '—' }}</strong></div>
        <div class="cifra"><span>Presión</span><strong>{{ $ciclo->presion !== null ? $ciclo->presion.' bar' : '—' }}</strong></div>
        <div class="cifra"><span>Duración</span><strong>{{ $ciclo->duracion_min ? $ciclo->duracion_min.' min' : '—' }}</strong></div>
        <div class="cifra"><span>Paquetes</span><strong>{{ $ciclo->paquetes->count() }}</strong></div>
    </div>

    <div class="tarjeta">
        <div class="titulo-tarjeta"><h2>Paquetes y en qué paciente se usaron</h2></div>
        @if ($ciclo->paquetes->isEmpty())
            <div class="vacio">Este ciclo no generó paquetes etiquetados.</div>
        @else
            <table>
                <thead><tr><th>Código</th><th>Contenido</th><th>Caduca</th><th>Estado</th><th>Usado en</th></tr></thead>
                <tbody>
                @foreach ($ciclo->paquetes as $p)
                    @php $e = $p->estadoVisible(); @endphp
                    <tr>
                        <td style="white-space:nowrap"><code>{{ $p->codigo }}</code></td>
                        <td>{{ $p->contenido }}</td>
                        <td>{{ $p->caduca_el->format('d/m/Y') }}</td>
                        <td><span class="etiqueta {{ ['disponible' => 'firmada', 'usado' => '', 'vencido' => 'roja', 'descartado' => 'gris'][$e] }}">{{ P::ESTADOS[$e] }}</span></td>
                        <td>@if ($p->atencion)<a href="{{ route('atenciones.show', $p->atencion) }}">{{ $p->atencion->historiaClinica->paciente->nombreCompleto() }}</a><span class="sub bloque">{{ $p->usado_en->timezone($z)->format('d/m/Y H:i') }} · {{ $p->usadoPor?->nombre }}</span>@else — @endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="rejilla dos-iguales separada">
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Controles</h2></div>
            @forelse ($ciclo->controles as $k)
                <div class="asunto"><div><strong>{{ K::TIPOS[$k->tipo] }}</strong> <span class="sub">· {{ $k->realizado_en->timezone($z)->format('d/m/Y H:i') }} · {{ $k->responsable->nombre }}{{ $k->observaciones ? ' · '.$k->observaciones : '' }}</span></div><span class="etiqueta {{ $k->resultado === 'conforme' ? 'firmada' : 'roja' }}">{{ $k->resultado === 'conforme' ? 'Conforme' : 'No conforme' }}</span></div>
            @empty
                <div class="vacio">Sin controles en este ciclo.</div>
            @endforelse
            @if ($ciclo->resultado !== 'anulado')
                <form method="post" action="{{ route('esterilizacion.controles.store') }}" class="fila-form">
                    @csrf
                    <input type="hidden" name="equipo" value="{{ $ciclo->equipo->uuid }}"><input type="hidden" name="ciclo" value="{{ $ciclo->uuid }}">
                    <div class="campo"><label>Control</label><select name="tipo">@foreach (K::TIPOS as $v => $t)<option value="{{ $v }}">{{ $t }}</option>@endforeach</select></div>
                    <div class="campo"><label>Resultado</label><select name="resultado"><option value="conforme">Conforme</option><option value="no_conforme">No conforme</option></select></div>
                    <div class="campo"><label>Fecha</label><input type="datetime-local" name="realizado_en" value="{{ now($z)->format('Y-m-d\TH:i') }}"></div>
                    <div class="campo" style="flex:1"><label>Observaciones</label><input name="observaciones" maxlength="2000"></div>
                    <button class="boton sec">Agregar</button>
                </form>
            @endif
        </div>
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Corregir</h2></div>
            @if ($ciclo->resultado === 'anulado')
                <p class="datos sub">El ciclo está anulado. Sus paquetes sin usar quedaron descartados.</p>
            @else
                <p class="datos sub" style="padding-bottom:0">Un ciclo cerrado no se edita. Si se registró mal o un control salió no conforme, anúlalo con el motivo y repite el ciclo. Los paquetes que aún no se usaron quedan descartados.</p>
                <form method="post" action="{{ route('esterilizacion.anular', $ciclo) }}" class="fila-form">
                    @csrf
                    <div class="campo" style="flex:1"><label>Motivo</label><input name="motivo" required maxlength="1000"></div>
                    <button class="boton peligro">Anular ciclo</button>
                </form>
            @endif
        </div>
    </div>
@endsection
