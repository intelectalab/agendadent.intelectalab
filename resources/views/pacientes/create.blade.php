@extends('layout')

@section('titulo', 'Registrar paciente')

@section('contenido')
    <div class="encabezado">
        <div>
            <h1>Registrar paciente</h1>
            <div class="sub">Se abre su historia clínica automáticamente en {{ auth()->user()->empresa->nombre_comercial ?? auth()->user()->empresa->razon_social }}.</div>
        </div>
    </div>

    @php
        $c = fn ($campo) => 'campo'.($errors->has($campo) ? ' invalido' : '');
    @endphp

    <div class="tarjeta">
        <form class="ficha" method="post" action="{{ route('pacientes.store') }}" novalidate>
            @csrf
            <div class="seccion primera">Identificación</div>

            <div class="{{ $c('tipo_documento') }}">
                <label for="tipo_documento">Tipo de documento</label>
                <select id="tipo_documento" name="tipo_documento">
                    @foreach (['DNI' => 'DNI', 'CE' => 'Carné de extranjería', 'PASAPORTE' => 'Pasaporte', 'SIN_DOCUMENTO' => 'Sin documento'] as $valor => $texto)
                        <option value="{{ $valor }}" @selected(old('tipo_documento', 'DNI') === $valor)>{{ $texto }}</option>
                    @endforeach
                </select>
                @error('tipo_documento')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="{{ $c('numero_documento') }}">
                <label for="numero_documento">Número de documento</label>
                <input id="numero_documento" name="numero_documento" value="{{ old('numero_documento') }}" inputmode="numeric" autocomplete="off">
                @error('numero_documento')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="ayuda">Con DNI se consulta RENIEC. Si el servicio no responde, el paciente se registra igual y la validación queda pendiente.</div>

            <div class="{{ $c('nombres') }}">
                <label for="nombres">Nombres</label>
                <input id="nombres" name="nombres" value="{{ old('nombres') }}">
                @error('nombres')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="{{ $c('apellido_paterno') }}">
                <label for="apellido_paterno">Apellido paterno</label>
                <input id="apellido_paterno" name="apellido_paterno" value="{{ old('apellido_paterno') }}">
                @error('apellido_paterno')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="{{ $c('apellido_materno') }}">
                <label for="apellido_materno">Apellido materno</label>
                <input id="apellido_materno" name="apellido_materno" value="{{ old('apellido_materno') }}">
                @error('apellido_materno')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="{{ $c('fecha_nacimiento') }}">
                <label for="fecha_nacimiento">Fecha de nacimiento</label>
                <input id="fecha_nacimiento" name="fecha_nacimiento" type="date" value="{{ old('fecha_nacimiento') }}">
                @error('fecha_nacimiento')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="{{ $c('sexo') }}">
                <label for="sexo">Sexo</label>
                <select id="sexo" name="sexo">
                    <option value="">Selecciona</option>
                    <option value="F" @selected(old('sexo') === 'F')>Femenino</option>
                    <option value="M" @selected(old('sexo') === 'M')>Masculino</option>
                </select>
                @error('sexo')<div class="error">{{ $message }}</div>@enderror
            </div>

            <div class="seccion">Contacto</div>
            <div class="{{ $c('telefono') }}">
                <label for="telefono">Teléfono</label>
                <input id="telefono" name="telefono" value="{{ old('telefono') }}" inputmode="tel">
                @error('telefono')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="{{ $c('correo') }}">
                <label for="correo">Correo</label>
                <input id="correo" name="correo" type="email" value="{{ old('correo') }}">
                @error('correo')<div class="error">{{ $message }}</div>@enderror
            </div>

            <div class="seccion">Apoderado (si es menor de edad)</div>
            <div class="{{ $c('apoderado_nombres') }}">
                <label for="apoderado_nombres">Nombre del apoderado</label>
                <input id="apoderado_nombres" name="apoderado_nombres" value="{{ old('apoderado_nombres') }}">
            </div>
            <div class="{{ $c('apoderado_documento') }}">
                <label for="apoderado_documento">Documento del apoderado</label>
                <input id="apoderado_documento" name="apoderado_documento" value="{{ old('apoderado_documento') }}">
            </div>

            <div class="acciones">
                <a href="{{ route('pacientes.index') }}" class="boton sec">Cancelar</a>
                <button type="submit" class="boton">Registrar paciente</button>
            </div>
        </form>
    </div>
@endsection
