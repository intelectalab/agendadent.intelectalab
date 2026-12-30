@extends('layout')
@section('titulo', 'Campañas')

@php use App\Domain\Campanias\Modelos\Campania as C; @endphp

@section('contenido')
    <div class="encabezado">
        <div><h1>Campañas de reactivación</h1><div class="sub">Solo les llegan a los pacientes que aceptaron recibir campañas</div></div>
        <a class="boton derecha" href="{{ route('campanias.create') }}">Nueva campaña</a>
    </div>

    <div class="cifras">
        <div class="cifra"><span>Campañas</span><strong>{{ $campanias->count() }}</strong></div>
        <div class="cifra"><span>Mensajes enviados</span><strong>{{ $campanias->sum('enviados') }}</strong></div>
        <div class="cifra"><span>Pacientes que agendaron</span><strong>{{ $campanias->sum('agendaron') }}</strong></div>
        <div class="cifra"><span>Conversión</span><strong>{{ $campanias->sum('enviados') ? round(100 * $campanias->sum('agendaron') / $campanias->sum('enviados'), 1) : 0 }} %</strong></div>
    </div>

    <div class="tarjeta">
        @if ($campanias->isEmpty())
            <div class="vacio">Aún no hay campañas. Crea una para recuperar a los pacientes que dejaron de venir.</div>
        @else
            <table>
                <thead><tr><th>Campaña</th><th>Tipo</th><th class="num">En la lista</th><th class="num">Excluidos</th><th class="num">Enviados</th><th class="num">Agendaron</th><th>Estado</th></tr></thead>
                <tbody>
                @foreach ($campanias as $c)
                    <tr class="enlace" onclick="location.href='{{ route('campanias.show', $c) }}'">
                        <td><a class="fila" href="{{ route('campanias.show', $c) }}"><strong>{{ $c->nombre }}</strong></a><span class="sub bloque">{{ $c->describirCriterio() }}</span></td>
                        <td>{{ C::TIPOS[$c->tipo] }}</td>
                        <td class="num">{{ $c->total }}</td><td class="num">{{ $c->excluidos }}</td><td class="num">{{ $c->enviados }}</td><td class="num">{{ $c->agendaron }}</td>
                        <td><span class="etiqueta {{ ['borrador' => 'gris', 'enviada' => '', 'cerrada' => 'firmada'][$c->estado] }}">{{ C::ESTADOS[$c->estado] }}</span>@if ($c->enviada_en)<span class="sub bloque">{{ $c->enviada_en->timezone(config('agendadent.zona_horaria'))->format('d/m/Y') }}</span>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
