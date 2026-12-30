@extends('layout')
@section('titulo', $campania->nombre)

@php use App\Domain\Campanias\Modelos\Campania as C; use App\Domain\Campanias\Modelos\CampaniaDestinatario as D; use App\Http\Controllers\ControlController as W; $z = config('agendadent.zona_horaria'); @endphp

@section('contenido')
    <div class="migas"><a href="{{ route('campanias.index') }}">Campañas</a> / {{ $campania->nombre }}</div>
    <div class="encabezado">
        <div><h1>{{ $campania->nombre }}</h1><div class="sub">{{ $campania->describirCriterio() }} · {{ $campania->canal === 'whatsapp' ? 'WhatsApp automático' : 'WhatsApp de recepción' }}</div></div>
        <div class="derecha botones">
            @if ($campania->estado === 'borrador')
                <form method="post" action="{{ route('campanias.rearmar', $campania) }}">@csrf<button class="boton sec">Actualizar lista</button></form>
                @if (($conteo['pendiente'] ?? 0) > 0)
                    <form method="post" action="{{ route('campanias.enviar', $campania) }}" onsubmit="return confirm('¿Enviar a {{ $conteo['pendiente'] }} paciente(s)?')">@csrf<button class="boton">{{ $campania->canal === 'whatsapp' ? 'Enviar a '.$conteo['pendiente'].' paciente(s)' : 'Empezar a enviar' }}</button></form>
                @endif
            @elseif ($campania->estado === 'enviada')
                <form method="post" action="{{ route('campanias.cerrar', $campania) }}">@csrf<button class="boton sec">Cerrar campaña</button></form>
            @endif
            <span class="etiqueta {{ ['borrador' => 'gris', 'enviada' => '', 'cerrada' => 'firmada'][$campania->estado] }}">{{ C::ESTADOS[$campania->estado] }}</span>
        </div>
    </div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif

    @if ($campania->estado === 'borrador')
        <div class="tarjeta alertas-equipo">
            <div class="aviso-linea"><strong>Vista previa.</strong> Le llegaría a {{ $conteo['pendiente'] ?? 0 }} paciente(s). Quedan fuera {{ $conteo['excluido'] ?? 0 }}:
                @foreach ($exclusiones as $m => $n){{ $loop->first ? '' : ', ' }}{{ $n }} {{ mb_strtolower(D::EXCLUSIONES[$m] ?? $m) }}@endforeach.</div>
            <div class="aviso-linea sub">El mensaje usa la plantilla <code>{{ $campania->plantilla_mensaje }}</code>: «Hola {nombre}, te saludamos de {{ $clinica }}. Hace tiempo que no te vemos y queremos saber cómo estás. Responde a este mensaje y te reservamos una cita.» No lleva datos clínicos.</div>
        </div>
    @endif

    <div class="cifras">
        <div class="cifra"><span>{{ $campania->estado === 'borrador' ? 'Le llegaría a' : 'Por enviar' }}</span><strong>{{ $conteo['pendiente'] ?? 0 }}</strong></div>
        <div class="cifra"><span>Enviados</span><strong>{{ ($conteo['enviado'] ?? 0) + ($conteo['respondio'] ?? 0) + ($conteo['agendo'] ?? 0) }}</strong></div>
        <div class="cifra"><span>Respondieron</span><strong>{{ ($conteo['respondio'] ?? 0) + ($conteo['agendo'] ?? 0) }}</strong></div>
        <div class="cifra"><span>Agendaron</span><strong>{{ $conteo['agendo'] ?? 0 }}</strong></div>
    </div>

    <div class="tarjeta">
        <form class="buscador" method="get">
            <div class="segmentado">
                @foreach (['todos' => 'Todos'] + D::ESTADOS as $v => $t)
                    @if ($v === 'todos' || ($conteo[$v] ?? 0))<button type="submit" name="ver" value="{{ $v }}" @class(['activo' => $ver === $v])>{{ $t }}{{ $v !== 'todos' ? ' · '.$conteo[$v] : '' }}</button>@endif
                @endforeach
            </div>
        </form>
        @if ($destinatarios->isEmpty())
            <div class="vacio">Nadie cumple el criterio.</div>
        @else
            <table>
                <thead><tr><th>Paciente</th><th>Por qué entra</th><th>Celular</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                @foreach ($destinatarios as $d)
                    <tr @class(['tenue' => $d->estado === 'excluido'])>
                        <td><a href="{{ route('pacientes.show', $d->paciente) }}">{{ $d->paciente->nombreCompleto() }}</a></td>
                        <td><span class="sub">{{ $d->razon }}</span></td>
                        <td class="mono">{{ $d->paciente->telefono ?? '—' }}</td>
                        <td><span class="etiqueta {{ ['pendiente' => 'gris', 'enviado' => '', 'fallido' => 'roja', 'respondio' => '', 'agendo' => 'firmada', 'excluido' => 'gris'][$d->estado] }}">{{ D::ESTADOS[$d->estado] }}</span>
                            @if ($d->estado === 'excluido')<span class="sub bloque">{{ D::EXCLUSIONES[$d->motivo_exclusion] ?? '' }}</span>@endif
                            @if ($d->cita)<span class="sub bloque">Cita {{ $d->cita->inicia_en->timezone($z)->format('d/m/Y') }}</span>@endif
                        </td>
                        <td style="white-space:nowrap">
                            @if ($campania->estado === 'borrador' && $d->estado === 'pendiente')
                                <form method="post" action="{{ route('campanias.excluir', [$campania, $d->id]) }}">@csrf<button class="boton sec chico">Quitar</button></form>
                            @elseif ($campania->estado === 'enviada' && $d->estado === 'pendiente' && $campania->canal === 'whatsapp_manual')
                                <a class="boton sec chico" target="_blank" rel="noopener" href="https://wa.me/{{ W::whatsapp($d->paciente->telefono) }}?text={{ rawurlencode('Hola '.strtok($d->paciente->nombres, ' ').', te saludamos de '.$clinica.'. Hace tiempo que no te vemos y queremos saber cómo estás. Responde a este mensaje y te reservamos una cita.') }}">Abrir WhatsApp</a>
                                <form method="post" action="{{ route('campanias.marcar', [$campania, $d->id]) }}" style="display:inline">@csrf<input type="hidden" name="estado" value="enviado"><button class="boton chico">Marcar enviado</button></form>
                            @elseif ($campania->estado === 'enviada' && in_array($d->estado, ['enviado', 'fallido']))
                                <form method="post" action="{{ route('campanias.marcar', [$campania, $d->id]) }}">@csrf<input type="hidden" name="estado" value="respondio"><button class="boton sec chico">Respondió</button></form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
