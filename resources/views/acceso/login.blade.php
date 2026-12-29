@extends('layout')

@section('titulo', 'Iniciar sesión')

@section('pantalla')
    <div class="acceso">
        <section class="acceso-arte">
            <span class="orbe a"></span><span class="orbe b"></span><span class="rejilla-deco"></span>
            <a class="marca" href="{{ route('login') }}"><span class="logo-icono">@include('partes.icono', ['n' => 'diente'])</span><span class="nombre">Agenda<b>Dent</b></span></a>
            <h2>La clínica dental, <em>en orden</em> de la cita al cobro.</h2>
            <p>Agenda por sillón, historia clínica con firma, planes de tratamiento, caja y reportes en un solo lugar, con cada clínica aislada de las demás.</p>
            <ul>
                <li><i>@include('partes.icono', ['n' => 'agenda'])</i>Agenda sin cruces por sillón ni por doctor</li>
                <li><i>@include('partes.icono', ['n' => 'firma'])</i>Historia clínica firmada que nadie puede alterar</li>
                <li><i>@include('partes.icono', ['n' => 'caja'])</i>Cuotas, pagos y cierre de caja con arqueo</li>
                <li><i>@include('partes.icono', ['n' => 'escudo'])</i>Roles, segundo factor y auditoría de accesos</li>
            </ul>
            <small>© {{ date('Y') }} GRUPO DE SOLUCIONES CREATIVAS</small>
        </section>

        <section class="acceso-panel">
            <div class="acceso-caja">
                <h1>Bienvenido</h1>
                <div class="sub">Ingresa con el correo que te asignó tu clínica.</div>
                <form method="post" action="{{ url('/login') }}" novalidate>
                    @csrf
                    <div class="campo @error('correo') invalido @enderror">
                        <label for="correo">Correo</label>
                        <input id="correo" name="correo" type="email" value="{{ old('correo') }}" autocomplete="username" autofocus placeholder="nombre@clinica.com">
                        @error('correo')<div class="error">{{ $message }}</div>@enderror
                    </div>
                    <div class="campo @error('clave') invalido @enderror">
                        <label for="clave">Contraseña</label>
                        <input id="clave" name="clave" type="password" autocomplete="current-password" placeholder="••••••••">
                        @error('clave')<div class="error">{{ $message }}</div>@enderror
                    </div>
                    <button class="boton" type="submit">Ingresar</button>
                </form>

                @if ($usuariosDemo)
                    <div class="cuentas-demo">
                        <h3>Cuentas de prueba <code>{{ config('agendadent.clave_demo') }}</code></h3>
                        @foreach ($usuariosDemo as $cuenta)
                            <button type="button" data-correo="{{ $cuenta['correo'] }}" data-clave="{{ config('agendadent.clave_demo') }}">
                                <span class="avatar">{{ mb_strtoupper(mb_substr($cuenta['correo'], 0, 2)) }}</span>
                                <span><strong>{{ $cuenta['rol'] }}</strong><span>{{ $cuenta['correo'] }} · {{ $cuenta['clinica'] }}</span></span>
                            </button>
                        @endforeach
                    </div>
                    <script>
                        document.querySelectorAll('.cuentas-demo button').forEach(b => b.addEventListener('click', () => {
                            document.getElementById('correo').value = b.dataset.correo;
                            document.getElementById('clave').value = b.dataset.clave;
                            document.querySelector('.acceso-caja form').requestSubmit();
                        }));
                    </script>
                @endif
            </div>
        </section>
    </div>
@endsection
