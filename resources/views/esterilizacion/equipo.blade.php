@extends('layout')
@section('titulo', $equipo->nombre)

@php use App\Domain\Esterilizacion\Modelos\Ciclo as C; use App\Domain\Esterilizacion\Modelos\Mantenimiento as M; use App\Domain\Esterilizacion\Modelos\ControlEsterilizacion as K; $z = config('agendadent.zona_horaria'); @endphp

@section('contenido')
    <div class="migas"><a href="{{ route('esterilizacion.index') }}">Esterilización</a> / {{ $equipo->nombre }}</div>
    <div class="encabezado">
        <div>
            <h1>{{ $equipo->nombre }}</h1>
            <div class="sub">{{ trim($equipo->marca.' '.$equipo->modelo) ?: 'Autoclave' }}{{ $equipo->serie ? ' · serie '.$equipo->serie : '' }}{{ $equipo->clase ? ' · clase '.$equipo->clase : '' }} · {{ $equipo->sede->nombre }}</div>
        </div>
        <a class="boton derecha" href="{{ route('esterilizacion.ciclos.create', ['equipo' => $equipo->uuid]) }}">Registrar ciclo</a>
    </div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif
    @foreach ($equipo->alertas() as $a)<div class="error-caja">{{ $a }}</div>@endforeach

    <div class="cifras">
        <div class="cifra"><span>Última calibración</span><strong>{{ $equipo->ultima_calibracion_en?->format('d/m/Y') ?? '—' }}</strong></div>
        <div class="cifra"><span>Próxima calibración</span><strong>{{ $equipo->proxima_calibracion_en?->format('d/m/Y') ?? '—' }}</strong></div>
        <div class="cifra"><span>Ciclos registrados</span><strong>{{ $equipo->ciclos->count() }}</strong></div>
        <div class="cifra"><span>Biológico</span><strong>{{ $equipo->frecuencia_biologico_dias ? 'cada '.$equipo->frecuencia_biologico_dias.' días' : '—' }}</strong></div>
    </div>

    <div class="rejilla dos-iguales">
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Controles periódicos</h2></div>
            @forelse ($equipo->controles as $k)
                <div class="asunto"><div><strong>{{ K::TIPOS[$k->tipo] }}</strong> <span class="sub">· {{ $k->realizado_en->timezone($z)->format('d/m/Y H:i') }}{{ $k->ciclo ? ' · ciclo '.$k->ciclo->numero_ciclo : '' }} · {{ $k->responsable->nombre }}{{ $k->observaciones ? ' · '.$k->observaciones : '' }}</span></div><span class="etiqueta {{ $k->resultado === 'conforme' ? 'firmada' : 'roja' }}">{{ $k->resultado === 'conforme' ? 'Conforme' : 'No conforme' }}</span></div>
            @empty
                <div class="vacio">Sin controles todavía.</div>
            @endforelse
            <form method="post" action="{{ route('esterilizacion.controles.store') }}" class="fila-form">
                @csrf
                <input type="hidden" name="equipo" value="{{ $equipo->uuid }}">
                <div class="campo"><label>Control</label><select name="tipo">@foreach (K::TIPOS as $v => $t)<option value="{{ $v }}" @selected($v === 'biologico')>{{ $t }}</option>@endforeach</select></div>
                <div class="campo"><label>Resultado</label><select name="resultado"><option value="conforme">Conforme</option><option value="no_conforme">No conforme</option></select></div>
                <div class="campo"><label>Fecha</label><input type="datetime-local" name="realizado_en" value="{{ now($z)->format('Y-m-d\TH:i') }}"></div>
                <div class="campo" style="flex:1"><label>Observaciones</label><input name="observaciones" maxlength="2000"></div>
                <button class="boton sec">Agregar</button>
            </form>
        </div>
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Calibraciones y reparaciones</h2></div>
            @forelse ($equipo->mantenimientos as $m)
                <div class="asunto"><div><strong>{{ M::TIPOS[$m->tipo] }}</strong> <span class="sub">· {{ $m->realizado_el->format('d/m/Y') }}{{ $m->proveedor ? ' · '.$m->proveedor : '' }}{{ $m->certificado ? ' · cert. '.$m->certificado : '' }}{{ $m->proxima_el ? ' · próxima '.$m->proxima_el->format('d/m/Y') : '' }}{{ $m->detalle ? ' · '.$m->detalle : '' }}</span></div></div>
            @empty
                <div class="vacio">Sin registros.</div>
            @endforelse
            <form method="post" action="{{ route('esterilizacion.mantenimiento', $equipo) }}" class="fila-form">
                @csrf
                <div class="campo"><label>Tipo</label><select name="tipo">@foreach (M::TIPOS as $v => $t)<option value="{{ $v }}">{{ $t }}</option>@endforeach</select></div>
                <div class="campo"><label>Fecha</label><input type="date" name="realizado_el" value="{{ now($z)->toDateString() }}" required></div>
                <div class="campo"><label>Próxima <span class="opcional">calibración</span></label><input type="date" name="proxima_el"></div>
                <div class="campo"><label>Proveedor</label><input name="proveedor" maxlength="120"></div>
                <div class="campo"><label>Certificado</label><input name="certificado" maxlength="80"></div>
                <button class="boton sec">Registrar</button>
            </form>
        </div>
    </div>

    <div class="tarjeta separada">
        <div class="titulo-tarjeta"><h2>Ciclos</h2></div>
        @if ($equipo->ciclos->isEmpty())
            <div class="vacio">Sin ciclos.</div>
        @else
            <table>
                <thead><tr><th>N.º</th><th>Fecha</th><th>Programa</th><th class="num">Paquetes</th><th>Responsable</th><th>Resultado</th></tr></thead>
                <tbody>
                @foreach ($equipo->ciclos as $c)
                    <tr class="enlace" onclick="location.href='{{ route('esterilizacion.ciclo', $c) }}'"><td><a class="fila" href="{{ route('esterilizacion.ciclo', $c) }}"><strong>{{ $c->numero_ciclo }}</strong></a></td><td>{{ $c->inicio_en->timezone($z)->format('d/m/Y H:i') }}</td><td>{{ $c->programa }}</td><td class="num">{{ $c->paquetes_count }}</td><td>{{ $c->responsable->nombre }}</td><td><span class="etiqueta {{ ['conforme' => 'firmada', 'no_conforme' => 'roja', 'anulado' => 'gris'][$c->resultado] }}">{{ C::RESULTADOS[$c->resultado] }}</span></td></tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
