@extends('layout')
@section('titulo', 'Formularios de admisión')

@section('contenido')
    <div class="encabezado">
        <div><h1>Formularios de admisión</h1><div class="sub">Lo que el paciente completa antes de su primera atención, en el portal o en recepción. Cada cambio crea una versión nueva.</div></div>
        <div class="derecha botones">
            @if ($versiones->isEmpty())<a class="boton sec" href="{{ route('formularios.create', ['sugerido' => 1]) }}">Empezar con el sugerido</a>@endif
            <a class="boton" href="{{ route('formularios.create') }}">Nuevo formulario</a>
        </div>
    </div>
    <div class="tarjeta">
        @if ($versiones->isEmpty())
            <div class="vacio">Aún no hay formularios. El sugerido trae alergias, medicación, enfermedades y motivo de consulta; puedes ajustarlo.</div>
        @else
            <table>
                <thead><tr><th>Formulario</th><th class="num">Versión</th><th class="num">Preguntas</th><th class="num">Respuestas</th><th>En el portal</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                @foreach ($versiones as $grupo => $vs)
                    @foreach ($vs as $f)
                        <tr @class(['tenue' => ! $f->activo && ! $loop->first])>
                            <td>@if ($loop->first)<strong>{{ $f->nombre }}</strong>@else<span class="sub">{{ $f->nombre }}</span>@endif</td>
                            <td class="num">{{ $f->version }}</td>
                            <td class="num">{{ count($f->campos) }}</td>
                            <td class="num">{{ $f->respuestas_count }}</td>
                            <td>{{ $f->en_portal ? 'Sí' : 'No' }}</td>
                            <td><span class="etiqueta {{ $f->activo ? 'firmada' : 'gris' }}">{{ $f->activo ? 'Vigente' : 'Archivada' }}</span></td>
                            <td style="white-space:nowrap">
                                @if ($loop->first)<a class="boton sec chico" href="{{ route('formularios.create', ['desde' => $f->uuid]) }}">Editar (nueva versión)</a>@endif
                                <form method="post" action="{{ route('formularios.activar', $f) }}" style="display:inline">@csrf<button class="boton sec chico">{{ $f->activo ? 'Archivar' : 'Usar esta' }}</button></form>
                            </td>
                        </tr>
                    @endforeach
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
