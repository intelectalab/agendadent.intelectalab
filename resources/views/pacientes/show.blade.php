@extends('layout')

@section('titulo', $paciente->nombreCompleto())

@section('contenido')
    <div class="migas"><a href="{{ route('pacientes.index') }}">Pacientes</a> / {{ $historia?->numero }}</div>
    <div class="encabezado">
        <div>
            <h1>{{ $paciente->nombreCompleto() }}</h1>
            <div class="sub">Historia clínica {{ $historia?->numero }} · {{ $paciente->edad() }} años</div>
        </div>
        <div class="derecha botones">
            @if (auth()->user()->tienePermiso('gestionar_citas'))
                <a class="boton sec" href="{{ route('agenda.citas.create', ['paciente' => $paciente->uuid]) }}">Agendar cita</a>
            @endif
            @if (auth()->user()->tienePermiso('registrar_pagos') && $deuda > 0)
                <a class="boton" href="{{ route('pagos.create', $paciente) }}">Registrar pago</a>
            @endif
        </div>
    </div>

    <div class="rejilla">
        <div class="columna">
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Datos administrativos</h2></div>
            <dl class="datos">
                <dt>Documento</dt>
                <dd class="mono">{{ $paciente->tipo_documento === 'SIN_DOCUMENTO' ? 'Sin documento' : $paciente->tipo_documento.' '.$paciente->numero_documento }}
                    @if ($paciente->validado_reniec_en) <span class="etiqueta">RENIEC</span> @endif</dd>
                <dt>Fecha de nacimiento</dt>
                <dd>{{ $paciente->fecha_nacimiento->format('d/m/Y') }}</dd>
                <dt>Sexo</dt>
                <dd>{{ $paciente->sexo === 'F' ? 'Femenino' : 'Masculino' }}</dd>
                <dt>Teléfono</dt>
                <dd class="mono">{{ $paciente->telefono ?? '—' }}</dd>
                <dt>Correo</dt>
                <dd>{{ $paciente->correo ?? '—' }}</dd>
                @if ($paciente->apoderado_nombres)
                    <dt>Apoderado</dt>
                    <dd>{{ $paciente->apoderado_nombres }} <span class="sub mono">{{ $paciente->apoderado_documento }}</span></dd>
                @endif
                <dt>Historia abierta</dt>
                <dd>{{ $historia?->abierta_en?->format('d/m/Y') }}</dd>
            </dl>
        </div>
        @if (auth()->user()->tienePermiso('ver_planes'))
            <div class="tarjeta">
                <div class="titulo-tarjeta"><h2>Estado de cuenta</h2></div>
                <div class="datos">
                    <dt>Deuda pendiente</dt>
                    <dd class="monto-grande {{ $deuda > 0 ? 'deuda' : '' }}">{{ soles($deuda) }}</dd>
                </div>
                @if ($pagos->isNotEmpty())
                    <div class="lista-corta">
                        @foreach ($pagos as $p)
                            <a href="{{ route('pagos.show', $p) }}"><span class="mono">{{ hora_local($p->recibido_en, 'd/m/Y') }}</span> <span>{{ \App\Domain\Cobranza\Modelos\Pago::MEDIOS[$p->medio] }}</span> <strong class="mono">{{ soles($p->monto) }}</strong></a>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif
        @if (auth()->user()->tienePermiso('ver_agenda'))
            <div class="tarjeta">
                <div class="titulo-tarjeta"><h2>Próximas citas</h2></div>
                @forelse ($citas as $c)
                    <a class="fila espera" href="{{ route('agenda.citas.show', $c) }}"><strong>{{ ucfirst(hora_local($c->inicia_en, 'd/m/Y H:i')) }}</strong><span>{{ $c->profesional->nombreCompleto() }}{{ $c->motivo ? ' · '.$c->motivo : '' }}</span></a>
                @empty
                    <div class="vacio chico">Sin citas próximas.</div>
                @endforelse
            </div>
        @endif
        </div>

        <div class="columna">
        <div class="tarjeta">
            <div class="titulo-tarjeta">
                <h2>Historia clínica</h2>
                @if ($puedeVerHistoria && auth()->user()->tienePermiso('registrar_atencion') && auth()->user()->profesional())
                    <a href="{{ route('atenciones.create', $paciente) }}" class="boton chico derecha">Nueva atención</a>
                @endif
            </div>

            @if (! $puedeVerHistoria)
                <div class="bloqueado">
                    <div class="candado" aria-hidden="true">&#128274;</div>
                    <strong>Tu rol no tiene acceso a la historia clínica</strong>
                    El perfil {{ auth()->user()->nombreRoles() }} ve solo los datos administrativos del paciente.<br>
                    Separar ambos accesos es un requisito de confidencialidad.
                </div>
            @elseif ($atenciones->isEmpty())
                <div class="vacio">Este paciente aún no tiene atenciones registradas.</div>
            @else
                <table>
                    <thead><tr><th>Fecha</th><th>Motivo</th><th class="ocultar-movil">Profesional</th><th>Estado</th></tr></thead>
                    <tbody>
                    @foreach ($atenciones as $a)
                        <tr class="enlace" onclick="location.href='{{ route('atenciones.show', $a) }}'">
                            <td class="mono">{{ $a->creado_en->timezone('America/Lima')->format('d/m/Y H:i') }}</td>
                            <td><a class="fila" href="{{ route('atenciones.show', $a) }}">{{ \Illuminate\Support\Str::limit($a->motivo_consulta, 60) }}</a>
                                @if ($a->corrige_atencion_id) <div class="sub">Corrección de una atención anterior</div> @endif</td>
                            <td class="ocultar-movil">{{ $a->profesional->nombreCompleto() }}</td>
                            <td>
                                @if ($a->estaFirmada())
                                    <span class="etiqueta firmada">Firmada</span>
                                    @if ($a->corregidaPor) <div class="sub">Tiene corrección</div> @endif
                                @else
                                    <span class="etiqueta borrador">Borrador</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        @if (auth()->user()->tienePermiso('ver_planes'))
            <div class="tarjeta">
                <div class="titulo-tarjeta">
                    <h2>Planes de tratamiento</h2>
                    @if (auth()->user()->tienePermiso('crear_plan'))
                        <a href="{{ route('planes.create', $paciente) }}" class="boton chico derecha">Nuevo plan</a>
                    @endif
                </div>
                @if ($planes->isEmpty())
                    <div class="vacio">Sin planes de tratamiento.</div>
                @else
                    <table>
                        <thead><tr><th>Plan</th><th class="num">Total</th><th class="num">Saldo</th><th>Estado</th></tr></thead>
                        <tbody>
                        @foreach ($planes as $pl)
                            <tr class="enlace" onclick="location.href='{{ route('planes.show', $pl) }}'">
                                <td><a class="fila" href="{{ route('planes.show', $pl) }}">{{ $pl->titulo }}</a><div class="sub">{{ hora_local($pl->creado_en, 'd/m/Y') }} · {{ $pl->items->count() }} {{ $pl->items->count() === 1 ? 'procedimiento' : 'procedimientos' }}</div></td>
                                <td class="num mono">{{ soles($pl->totalPresupuesto()) }}</td>
                                <td class="num mono">{{ $pl->estaAceptado() ? soles($pl->saldo()) : '—' }}</td>
                                <td><span class="etiqueta plan-{{ $pl->estado }}">{{ \App\Domain\Cobranza\Modelos\PlanTratamiento::ESTADOS[$pl->estado] }}</span></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        @endif
        </div>
    </div>
@endsection
