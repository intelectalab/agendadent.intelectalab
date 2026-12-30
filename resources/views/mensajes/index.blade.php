@extends('layout')
@section('titulo', 'Mensajes enviados')

@section('contenido')
    <div class="migas"><a href="{{ route('controles.index') }}">Controles</a></div>
    <div class="encabezado">
        <div>
            <h1>Mensajes de WhatsApp</h1>
            <div class="sub">Recordatorios automáticos todos los días a las {{ config('agendadent.whatsapp.hora_envio') }}: citas del día siguiente y controles por vencer.</div>
        </div>
        <form class="derecha" method="post" action="{{ route('mensajes.enviar') }}" onsubmit="return confirm('¿Enviar ahora los recordatorios pendientes de hoy?')">
            @csrf <button class="boton" type="submit">Enviar recordatorios ahora</button>
        </form>
    </div>

    @if ($simulado)
        <div class="nota">Modo simulado: todavía no hay credenciales de WhatsApp Business, así que los mensajes se registran pero no llegan al paciente. Para activarlos, la empresa agrega su cuenta de Meta en el archivo <code>.env</code>.</div>
    @endif

    <div class="cifras">
        <div class="cifra"><span>Últimos 30 días</span><strong>{{ $total }}</strong></div>
        <div class="cifra"><span>Entregados o leídos</span><strong>{{ ($conteo['entregado'] ?? 0) + ($conteo['leido'] ?? 0) }}</strong></div>
        <div class="cifra"><span>Enviados</span><strong>{{ $conteo['enviado'] ?? 0 }}</strong></div>
        <div @class(['cifra', 'deuda' => ($conteo['fallido'] ?? 0) > 0])><span>Fallidos</span><strong>{{ $conteo['fallido'] ?? 0 }}</strong></div>
    </div>

    <div class="tarjeta">
        <form class="buscador" method="get">
            <div class="segmentado">
                <button type="submit" name="estado" value="" @class(['activo' => ! $estado])>Todos</button>
                @foreach (\App\Domain\Mensajeria\Modelos\MensajeEnviado::ESTADOS as $clave => $nombre)
                    <button type="submit" name="estado" value="{{ $clave }}" @class(['activo' => $estado === $clave])>{{ $nombre }}</button>
                @endforeach
            </div>
        </form>
        @if ($mensajes->isEmpty())
            <div class="vacio">Todavía no se ha enviado ningún mensaje.</div>
        @else
            <table>
                <thead><tr><th>Fecha</th><th>Paciente</th><th>Tipo</th><th>Cómo salió</th><th>Estado</th></tr></thead>
                <tbody>
                @foreach ($mensajes as $m)
                    <tr>
                        <td class="mono">{{ $m->creado_en->timezone(config('agendadent.zona_horaria'))->format('d/m H:i') }}</td>
                        <td><a href="{{ route('pacientes.show', $m->paciente) }}"><strong>{{ $m->paciente->nombreCompleto() }}</strong></a><span class="sub bloque mono">{{ $m->telefono }}</span></td>
                        <td>{{ \App\Domain\Mensajeria\Modelos\MensajeEnviado::ORIGENES[$m->origen] }}</td>
                        <td>{{ $m->canal === 'whatsapp_manual' ? 'A mano, por '.$m->usuario?->nombre : ($m->usuario ? 'Automático, lanzado por '.$m->usuario->nombre : 'Automático') }}</td>
                        <td>
                            <span @class(['etiqueta', 'firmada' => in_array($m->estado, ['entregado', 'leido']), 'borrador' => in_array($m->estado, ['encolado', 'enviado']), 'rojo' => $m->estado === 'fallido'])>{{ \App\Domain\Mensajeria\Modelos\MensajeEnviado::ESTADOS[$m->estado] }}</span>
                            @if ($m->error)<span class="sub bloque">{{ $m->error }}</span>@endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @if ($mensajes->hasPages())
                <div class="acciones" style="padding:12px 20px">
                    @if ($mensajes->previousPageUrl())<a class="boton sec chico" href="{{ $mensajes->previousPageUrl() }}">Anteriores</a>@endif
                    <span class="sub">Página {{ $mensajes->currentPage() }} de {{ $mensajes->lastPage() }}</span>
                    @if ($mensajes->nextPageUrl())<a class="boton sec chico" href="{{ $mensajes->nextPageUrl() }}">Siguientes</a>@endif
                </div>
            @endif
        @endif
    </div>
@endsection
