@extends('layout')
@section('titulo', $usuario->exists ? $usuario->nombre : 'Nuevo usuario')

@php
    $rolesUsuario = old('roles', $usuario->exists ? $usuario->roles->pluck('id')->map(fn ($i) => (string) $i)->all() : []);
    $descripciones = [
        'admin' => 'Configura la clínica, usuarios, precios y caja. No ve contenido clínico.',
        'odontologo_titular' => 'Acceso clínico completo, planes y reportes. Único rol que puede combinar clínica y caja.',
        'odontologo_asociado' => 'Registra y firma atenciones; crea planes.',
        'asistente' => 'Agenda y lectura de la historia clínica.',
        'recepcion' => 'Agenda, pacientes, cobros y caja. Sin acceso clínico.',
        'contador' => 'Reportes e historial de cierres de caja.',
    ];
@endphp

@section('contenido')
    <div class="migas"><a href="{{ route('usuarios.index') }}">Usuarios</a> › {{ $usuario->exists ? $usuario->nombre : 'Nuevo usuario' }}</div>
    <div class="encabezado"><h1>{{ $usuario->exists ? $usuario->nombre : 'Nuevo usuario' }}</h1></div>

    @if (session('clave_temporal'))
        <div class="clave-temporal">
            <span>Contraseña temporal</span>
            <strong class="mono">{{ session('clave_temporal') }}</strong>
            <small>Se muestra una sola vez. El usuario deberá cambiarla al ingresar.</small>
        </div>
    @endif
    @if ($errors->has('roles'))<div class="error-caja">{{ $errors->first('roles') }}</div>@endif

    <div class="tarjeta">
        <form class="ficha" method="post" action="{{ $usuario->exists ? route('usuarios.update', $usuario) : route('usuarios.store') }}">
            @csrf
            @if ($usuario->exists) @method('put') @endif

            <div @class(['campo', 'invalido' => $errors->has('nombre')])>
                <label for="nombre">Nombre para mostrar</label>
                <input id="nombre" name="nombre" maxlength="160" required value="{{ old('nombre', $usuario->nombre) }}" placeholder="Ej. Dra. Lucía Ramos">
                @error('nombre')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div @class(['campo', 'invalido' => $errors->has('correo')])>
                <label for="correo">Correo de acceso</label>
                @if ($usuario->exists)
                    <input id="correo" value="{{ $usuario->correo }}" disabled>
                @else
                    <input id="correo" name="correo" type="email" maxlength="120" required value="{{ old('correo') }}">
                @endif
                @error('correo')<div class="error">{{ $message }}</div>@enderror
            </div>

            <div class="seccion">Rol</div>
            <div class="campo ancho roles-lista">
                @foreach ($roles as $rol)
                    <label class="casilla rol">
                        <input type="checkbox" name="roles[]" value="{{ $rol->id }}" data-codigo="{{ $rol->codigo }}" @checked(in_array((string) $rol->id, $rolesUsuario, true))>
                        <span><strong>{{ $rol->nombre }}</strong><small>{{ $descripciones[$rol->codigo] ?? '' }}</small></span>
                    </label>
                @endforeach
            </div>

            <div class="seccion bloque-profesional">Datos del profesional</div>
            <div class="campo bloque-profesional">
                <label for="p-tipo">Documento</label>
                <div class="campo-doble">
                    <select id="p-tipo" name="profesional[tipo_documento]">
                        @foreach (['DNI', 'CE', 'PASAPORTE'] as $t)<option @selected(old('profesional.tipo_documento', $profesional?->tipo_documento) === $t)>{{ $t }}</option>@endforeach
                    </select>
                    <input name="profesional[numero_documento]" maxlength="20" value="{{ old('profesional.numero_documento', $profesional?->numero_documento) }}" aria-label="Número de documento">
                </div>
                @error('profesional.numero_documento')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div @class(['campo', 'bloque-profesional', 'invalido' => $errors->has('profesional.numero_colegiatura')])>
                <label for="p-cop">N.º de colegiatura (COP)</label>
                <input id="p-cop" name="profesional[numero_colegiatura]" maxlength="20" value="{{ old('profesional.numero_colegiatura', $profesional?->numero_colegiatura) }}">
                @error('profesional.numero_colegiatura')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div @class(['campo', 'bloque-profesional', 'invalido' => $errors->has('profesional.nombres')])>
                <label for="p-nombres">Nombres</label>
                <input id="p-nombres" name="profesional[nombres]" maxlength="120" value="{{ old('profesional.nombres', $profesional?->nombres) }}">
                @error('profesional.nombres')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div @class(['campo', 'bloque-profesional', 'invalido' => $errors->has('profesional.apellidos')])>
                <label for="p-apellidos">Apellidos</label>
                <input id="p-apellidos" name="profesional[apellidos]" maxlength="120" value="{{ old('profesional.apellidos', $profesional?->apellidos) }}">
                @error('profesional.apellidos')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="campo bloque-profesional">
                <label for="p-esp">Especialidad <span class="opcional">opcional</span></label>
                <input id="p-esp" name="profesional[especialidad]" maxlength="120" value="{{ old('profesional.especialidad', $profesional?->especialidad) }}">
            </div>
            <div @class(['campo', 'bloque-profesional', 'invalido' => $errors->has('tipo_licencia')])>
                <label for="licencia">Licencia</label>
                @php $licActual = $usuario->licencia_pendiente ?? $usuario->tipo_licencia; @endphp
                <select id="licencia" name="licencia">
                    <option value="completa" @selected(old('licencia', $licActual) !== 'temporal')>Completa · sin tope de uso</option>
                    <option value="temporal" @selected(old('licencia', $licActual) === 'temporal')>Temporal · cuota mensual (asociado que viene algunos días)</option>
                </select>
                <div class="ayuda-campo">La licencia cambia cuánto puede hacer en el mes, no lo que puede hacer.{{ $usuario->licencia_pendiente ? ' Pasa a temporal desde '.$usuario->licencia_pendiente_desde.'.' : '' }}</div>
                @error('tipo_licencia')<div class="error">{{ $message }}</div>@enderror
            </div>

            @if ($usuario->exists)
                <div class="seccion">Estado</div>
                <div class="campo casillas ancho">
                    <label><input type="checkbox" name="activo" value="1" @checked(old('activo', $usuario->activo))> Cuenta activa. Si la desactivas, se cierran sus sesiones y no podrá ingresar.</label>
                </div>
            @endif

            <div class="acciones">
                <a class="boton sec" href="{{ route('usuarios.index') }}">Cancelar</a>
                <button class="boton" type="submit">{{ $usuario->exists ? 'Guardar cambios' : 'Crear usuario' }}</button>
            </div>
        </form>
    </div>

    @if ($usuario->exists)
        <div class="tarjeta" style="margin-top:20px">
            <div class="titulo-tarjeta"><h2>Acceso</h2></div>
            <div class="acciones-cita">
                <form method="post" action="{{ route('usuarios.restablecer-clave', $usuario) }}" onsubmit="return confirm('¿Generar una contraseña temporal nueva? Se cerrarán sus sesiones.')">@csrf<button class="boton sec" type="submit">Restablecer contraseña</button></form>
                @if ($usuario->segundo_factor_activado_en)
                    <form method="post" action="{{ route('usuarios.quitar-segundo-factor', $usuario) }}" onsubmit="return confirm('¿Quitar su segundo factor? Úsalo si perdió su teléfono.')">@csrf<button class="boton sec" type="submit">Quitar segundo factor</button></form>
                    <span class="sub">Segundo factor activo desde {{ hora_local($usuario->segundo_factor_activado_en, 'd/m/Y') }}</span>
                @else
                    <span class="sub">Sin segundo factor.</span>
                @endif
            </div>
        </div>
    @endif

    <script>
    (function () {
        const casillas = document.querySelectorAll('input[name="roles[]"]');
        const bloques = document.querySelectorAll('.bloque-profesional');
        function actualizar() {
            const odontologo = [...casillas].some(c => c.checked && c.dataset.codigo.startsWith('odontologo'));
            bloques.forEach(b => b.style.display = odontologo ? '' : 'none');
        }
        casillas.forEach(c => c.addEventListener('change', actualizar));
        actualizar();
    })();
    </script>
@endsection
