@extends('layout')

@section('titulo', $paciente->nombreCompleto())

@section('contenido')
    <div class="migas"><a href="{{ route('pacientes.index') }}">Pacientes</a> / {{ $historia?->numero }}</div>
    <div class="encabezado">
        <div>
            <h1>{{ $paciente->nombreCompleto() }}</h1>
            <div class="sub">Historia clínica {{ $historia?->numero }} · {{ $paciente->edad() }} años</div>
        </div>
    </div>

    <div class="rejilla">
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
    </div>
@endsection
