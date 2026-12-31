<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('titulo', 'Portal') · {{ $portalEmpresa->nombre_comercial ?? $portalEmpresa->razon_social }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/agendadent.css') }}?v={{ filemtime(public_path('css/agendadent.css')) }}">
    <meta name="robots" content="noindex">
</head>
<body class="portal">
@include('partes.cargador')
    @php $cuentaPortal = auth('paciente')->user(); @endphp
    <header class="portal-barra">
        <a class="portal-marca" href="{{ route('portal.inicio', $portalEmpresa->uuid) }}"><span class="logo-icono">@include('partes.icono', ['n' => 'diente'])</span>{{ $clinicaPortal }}</a>
        @if ($cuentaPortal)
            <div class="portal-cuenta"><span>{{ $cuentaPortal->paciente->nombres }}</span>
                <form method="post" action="{{ route('portal.salir', $portalEmpresa->uuid) }}" data-confirmar-salida>@csrf<button class="boton sec chico">Salir</button></form>
            </div>
        @endif
    </header>
    <main class="portal-contenido animar">
        @if (session('ok'))<div class="portal-aviso">{{ session('ok') }}</div>@endif
        @yield('contenido')
    </main>
    <footer class="portal-pie">Portal del paciente · tus datos clínicos los ve solo tu odontólogo</footer>
<script src="{{ asset('js/agendadent.js') }}?v={{ filemtime(public_path('js/agendadent.js')) }}" defer></script>
</body>
</html>
