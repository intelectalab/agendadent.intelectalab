@extends('layout')
@section('titulo', 'Agenda')

@php
    $inicio = $config['hora_inicio']; $fin = $config['hora_fin']; $paso = $config['casillero_minutos'];
    $alto = 44; // px por casillero
    $pxMin = $alto / $paso;
    $anterior = $fecha->copy()->subDay()->format('Y-m-d');
    $siguiente = $fecha->copy()->addDay()->format('Y-m-d');
    $hoy = now($zona)->format('Y-m-d');
    $puedeGestionar = auth()->user()->tienePermiso('gestionar_citas');
@endphp

@section('contenido')
    <div class="encabezado">
        <div>
            <h1>Agenda</h1>
            <div class="sub">{{ ucfirst($fecha->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY')) }} · {{ $sede?->nombre }} · {{ $citas->count() }} {{ $citas->count() === 1 ? 'cita' : 'citas' }}</div>
        </div>
        <div class="derecha controles-dia">
            <a class="boton sec chico" href="{{ route('agenda.index', ['fecha' => $anterior, 'sede' => $sede?->uuid]) }}" aria-label="Día anterior">‹</a>
            <a class="boton sec chico" href="{{ route('agenda.index', ['fecha' => $hoy, 'sede' => $sede?->uuid]) }}">Hoy</a>
            <a class="boton sec chico" href="{{ route('agenda.index', ['fecha' => $siguiente, 'sede' => $sede?->uuid]) }}" aria-label="Día siguiente">›</a>
            <form method="get" action="{{ route('agenda.index') }}" class="en-linea">
                <input type="date" name="fecha" value="{{ $fecha->format('Y-m-d') }}" onchange="this.form.submit()" aria-label="Ir a fecha">
                @if ($sedes->count() > 1)
                    <select name="sede" onchange="this.form.submit()" aria-label="Sede">
                        @foreach ($sedes as $s)<option value="{{ $s->uuid }}" @selected($s->is($sede))>{{ $s->nombre }}</option>@endforeach
                    </select>
                @endif
            </form>
            @if ($puedeGestionar)
                <a href="{{ route('agenda.citas.create', ['fecha' => $fecha->format('Y-m-d')]) }}" class="boton">Nueva cita</a>
            @endif
        </div>
    </div>

    <div class="agenda-rejilla">
        <div class="tarjeta calendario">
            @if ($sillones->isEmpty())
                <div class="vacio">Esta sede no tiene sillones activos. El administrador puede crearlos en Configuración.</div>
            @else
                <div class="cal" style="--columnas: {{ $sillones->count() }}" @if ($fecha->isSameDay(now($zona))) data-agenda-hoy @endif data-inicio="{{ $inicio }}" data-fin="{{ $fin }}" data-px-min="{{ $pxMin }}" data-paso="{{ $paso }}" data-fecha="{{ $fecha->format('Y-m-d') }}">
                    <div class="cal-cab"></div>
                    @foreach ($sillones as $sillon)<div class="cal-cab">{{ $sillon->nombre }}</div>@endforeach

                    <div class="cal-horas" style="height: {{ ($fin - $inicio) * 60 * $pxMin }}px">
                        @for ($h = $inicio; $h < $fin; $h++)
                            <div style="top: {{ ($h - $inicio) * 60 * $pxMin }}px">{{ sprintf('%02d:00', $h) }}</div>
                        @endfor
                    </div>
                    @foreach ($sillones as $sillon)
                        <div class="cal-col" data-sillon="{{ $sillon->uuid }}" style="height: {{ ($fin - $inicio) * 60 * $pxMin }}px">
                            @if ($puedeGestionar)
                                @for ($m = 0; $m < ($fin - $inicio) * 60; $m += $paso)
                                    @php $hora = sprintf('%02d:%02d', $inicio + intdiv($m, 60), $m % 60); @endphp
                                    <a class="hueco" style="top: {{ $m * $pxMin }}px; height: {{ $alto }}px" href="{{ route('agenda.citas.create', ['fecha' => $fecha->format('Y-m-d'), 'hora' => $hora, 'sillon' => $sillon->uuid]) }}" title="Nueva cita a las {{ $hora }}"></a>
                                @endfor
                            @endif
                            @foreach ($citas->where('sillon_id', $sillon->id) as $cita)
                                @php
                                    $ini = $cita->inicia_en->copy()->timezone($zona);
                                    $minDesde = ($ini->hour - $inicio) * 60 + $ini->minute;
                                    $dur = $cita->inicia_en->diffInMinutes($cita->termina_en);
                                @endphp
                                <a @class(["cita", "estado-".$cita->estado, "corta" => $dur < 45, "movible" => $puedeGestionar && $cita->esEditable()]) href="{{ route('agenda.citas.show', $cita) }}" @if ($puedeGestionar && $cita->esEditable()) data-mover="{{ route('agenda.citas.mover', $cita) }}" data-duracion="{{ $dur }}" @endif style="top: {{ max(0, $minDesde) * $pxMin }}px; height: {{ max(22, $dur * $pxMin - 3) }}px">
                                    <strong>{{ $ini->format('H:i') }} · {{ $cita->paciente->nombreCompleto() }}</strong>
                                    <span>{{ $cita->profesional->nombreCompleto() }}{{ $cita->motivo ? ' · '.$cita->motivo : '' }}</span>
                                    <em>{{ \App\Domain\Agenda\Modelos\Cita::ESTADOS[$cita->estado] }}</em>
                                </a>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <aside>
            <div class="tarjeta">
                <div class="titulo-tarjeta"><h2>Sala de espera</h2><span class="etiqueta gris derecha">{{ $salaDeEspera->count() }}</span></div>
                @forelse ($salaDeEspera as $cita)
                    <a class="fila espera" href="{{ route('agenda.citas.show', $cita) }}">
                        <strong>{{ $cita->paciente->nombreCompleto() }}</strong>
                        <span>Llegó {{ $cita->llego_el->timezone($zona)->format('H:i') }} · espera {{ $cita->minutosDeEspera() }} min · {{ $cita->sillon->nombre ?? '' }}</span>
                    </a>
                @empty
                    <div class="vacio chico">Nadie esperando.</div>
                @endforelse
            </div>
            @if ($huecos->isNotEmpty() || $enEspera->isNotEmpty())
                <div class="tarjeta" style="margin-top:16px">
                    <div class="titulo-tarjeta"><h2>Lista de espera</h2><a class="derecha sub" href="{{ route('lista-espera.index') }}">Ver todo</a></div>
                    @foreach ($huecos as $h)
                        <div class="hueco-libre">
                            <span class="sub">Se liberó {{ $h['cita']->inicia_en->timezone($zona)->format('H:i') }}–{{ $h['cita']->termina_en->timezone($zona)->format('H:i') }} · {{ $h['cita']->sillon->nombre ?? '' }}</span>
                            @foreach ($h['candidatos'] as $e)
                                <a class="fila espera" href="{{ route('agenda.citas.create', ['paciente' => $e->paciente->uuid, 'sillon' => $h['cita']->sillon->uuid ?? null, 'fecha' => $fecha->format('Y-m-d'), 'hora' => $h['cita']->inicia_en->timezone($zona)->format('H:i'), 'motivo' => $e->servicio?->nombre]) }}">
                                    <strong>{{ $e->paciente->nombreCompleto() }}@if ($e->prioridad === 'alta') <span class="etiqueta naranja">Prioridad</span>@endif</strong>
                                    <span>{{ $e->paciente->telefono ?? 'Sin teléfono' }}{{ $e->servicio ? ' · '.$e->servicio->nombre : '' }} · Agendar aquí</span>
                                </a>
                            @endforeach
                        </div>
                    @endforeach
                    @if ($huecos->isEmpty())
                        <div class="vacio chico">{{ $enEspera->count() }} {{ $enEspera->count() === 1 ? 'paciente puede' : 'pacientes pueden' }} venir este día si se libera un espacio.</div>
                    @endif
                </div>
            @endif
            @if ($canceladas->isNotEmpty())
                <div class="tarjeta" style="margin-top:16px">
                    <div class="titulo-tarjeta"><h2>Canceladas</h2><span class="etiqueta gris derecha">{{ $canceladas->count() }}</span></div>
                    @foreach ($canceladas as $cita)
                        <a class="fila espera" href="{{ route('agenda.citas.show', $cita) }}">
                            <strong>{{ $cita->inicia_en->timezone($zona)->format('H:i') }} · {{ $cita->paciente->nombreCompleto() }}</strong>
                            <span>{{ $cita->motivo_cancelacion }}</span>
                        </a>
                    @endforeach
                </div>
            @endif
            <div class="leyenda">
                @foreach (['programada', 'confirmada', 'en_sala_espera', 'en_atencion', 'atendida', 'no_asistio'] as $e)
                    <span><i class="estado-{{ $e }}"></i>{{ \App\Domain\Agenda\Modelos\Cita::ESTADOS[$e] }}</span>
                @endforeach
            </div>
            @if ($puedeGestionar)
                <p class="leyenda-arrastre">Arrastra una cita programada o confirmada para cambiarla de hora o de sillón.</p>
            @endif
        </aside>
    </div>
@endsection
