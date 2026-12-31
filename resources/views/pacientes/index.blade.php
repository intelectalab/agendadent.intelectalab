@extends('layout')
@section('titulo', 'Pacientes')

@section('contenido')
    <div class="encabezado">
        <div>
            <h1>Pacientes</h1>
            <div class="sub">{{ auth()->user()->empresa->nombre_comercial ?? auth()->user()->empresa->razon_social }} · {{ $pacientes->count() }} {{ $pacientes->count() === 1 ? 'paciente' : 'pacientes' }}{{ $buscar !== '' ? ' encontrados' : '' }}</div>
        </div>
        <div class="derecha acciones-encabezado">
            @if (auth()->user()->tienePermiso('importar_pacientes'))
                <a href="{{ route('pacientes.importar') }}" class="boton sec">Importar desde Excel</a>
            @endif
            @if (auth()->user()->tienePermiso('registrar_paciente'))
                <a href="{{ route('pacientes.create') }}" class="boton">Registrar paciente</a>
            @endif
        </div>
    </div>

    <div class="tarjeta">
        <form class="buscador" method="get" action="{{ route('pacientes.index') }}">
            <input type="search" name="buscar" value="{{ $buscar }}" placeholder="Buscar por nombre o documento" aria-label="Buscar paciente">
            <button class="boton sec" type="submit">Buscar</button>
        </form>

        @if ($pacientes->isEmpty())
            <div class="vacio">
                @if ($buscar !== '')
                    No hay pacientes que coincidan con «{{ $buscar }}» en esta clínica.
                @else
                    Aún no hay pacientes registrados en esta clínica.
                @endif
            </div>
        @else
            <table>
                <thead>
                <tr>
                    <th>Historia</th>
                    <th>Paciente</th>
                    <th>Documento</th>
                    <th class="ocultar-movil">Edad</th>
                    <th class="ocultar-movil">Teléfono</th>
                    <th class="ocultar-movil">RENIEC</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($pacientes as $p)
                    <tr class="enlace" onclick="location.href='{{ route('pacientes.show', $p) }}'">
                        <td class="mono">{{ $p->historiaClinica?->numero ?? '—' }}</td>
                        <td><a class="fila" href="{{ route('pacientes.show', $p) }}"><strong>{{ $p->nombreCompleto() }}</strong></a></td>
                        <td class="mono">{{ $p->tipo_documento === 'SIN_DOCUMENTO' ? 'Sin documento' : $p->tipo_documento.' '.$p->numero_documento }}</td>
                        <td class="ocultar-movil mono">{{ $p->edad() }} años</td>
                        <td class="ocultar-movil mono">{{ $p->telefono ?? '—' }}</td>
                        <td class="ocultar-movil">
                            @if ($p->validado_reniec_en)
                                <span class="etiqueta">Validado</span>
                            @elseif ($p->tipo_documento === 'DNI')
                                <span class="etiqueta gris">Pendiente</span>
                            @else
                                <span class="etiqueta gris">No aplica</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
