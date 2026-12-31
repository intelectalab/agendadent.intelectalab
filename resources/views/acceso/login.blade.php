@extends('layout')

@section('titulo', 'Iniciar sesión')

@section('pantalla')
    <div class="acceso">
        @include('acceso.arte')

        <section class="acceso-panel">
            <div class="acceso-caja">
                <h1>Bienvenido</h1>
                <div class="sub">Ingresa con el correo que te asignó tu clínica.</div>
                <form method="post" action="{{ route('login') }}" novalidate data-ingreso>
                    @csrf
                    <div class="campo @error('correo') invalido @enderror">
                        <label for="correo">Correo</label>
                        <input id="correo" name="correo" type="email" value="{{ old('correo') }}" autocomplete="username" autofocus placeholder="nombre@clinica.com">
                        @error('correo')<div class="error">{{ $message }}</div>@enderror
                    </div>
                    <div class="campo @error('clave') invalido @enderror">
                        <label for="clave" class="con-enlace">Contraseña <a href="{{ route('clave.olvide') }}">¿La olvidaste?</a></label>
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
                    @php $empresaDemo = \App\Domain\Empresa\Modelos\Empresa::orderBy('id')->first(); @endphp
                    @if ($empresaDemo)<p class="sub" style="margin-top:12px">Portal del paciente: <a href="{{ route('portal.ingresar', $empresaDemo->uuid) }}">entrar</a> con <code>paciente@sonrisa.demo</code></p>@endif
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
