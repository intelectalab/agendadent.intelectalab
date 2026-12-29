@extends('layout')
@section('titulo', 'Usuarios')

@section('contenido')
    <div class="encabezado">
        <div><h1>Usuarios</h1><div class="sub">Personal con acceso a {{ auth()->user()->empresa->nombre_comercial ?? auth()->user()->empresa->razon_social }}</div></div>
        <a href="{{ route('usuarios.create') }}" class="boton derecha">Nuevo usuario</a>
    </div>
    <div class="tarjeta">
        <table>
            <thead><tr><th>Nombre</th><th class="ocultar-movil">Correo</th><th>Rol</th><th class="ocultar-movil">Segundo factor</th><th class="ocultar-movil">Último acceso</th><th></th></tr></thead>
            <tbody>
            @foreach ($usuarios as $u)
                <tr @class(['inactivo' => ! $u->activo])>
                    <td>{{ $u->nombre }} @unless ($u->activo)<span class="etiqueta gris">Inactivo</span>@endunless @if ($u->debe_cambiar_clave)<span class="etiqueta borrador">Clave temporal</span>@endif</td>
                    <td class="ocultar-movil">{{ $u->correo }}</td>
                    <td>{{ $u->nombreRoles() }}</td>
                    <td class="ocultar-movil">{!! $u->segundo_factor_activado_en ? '<span class="etiqueta">Activo</span>' : '<span class="etiqueta gris">No</span>' !!}</td>
                    <td class="ocultar-movil mono">{{ $u->ultimo_acceso_en ? hora_local($u->ultimo_acceso_en) : 'Nunca' }}</td>
                    <td class="num"><a href="{{ route('usuarios.edit', $u) }}">Editar</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endsection
