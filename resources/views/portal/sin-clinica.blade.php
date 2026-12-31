<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Portal del paciente · AgendaDent</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/agendadent.css') }}?v={{ filemtime(public_path('css/agendadent.css')) }}">
    <meta name="robots" content="noindex">
</head>
<body class="portal">
@include('partes.cargador')
    <header class="portal-barra">
        <a class="portal-marca" href="{{ route('comercial') }}"><span class="logo-icono">@include('partes.icono', ['n' => 'diente'])</span>AgendaDent</a>
    </header>
    <main class="portal-contenido animar">
        <div class="tarjeta portal-caja">
            <h1>Portal del paciente</h1>
            <p class="sub">Para entrar usa el enlace que te envió tu clínica por correo o WhatsApp. Ese enlace te lleva directo al portal de tu clínica.</p>
            <p class="sub">¿No lo tienes? Pídele a tu clínica que te envíe uno nuevo.</p>
        </div>
    </main>
    <footer class="portal-pie">Portal del paciente · tus datos clínicos los ve solo tu odontólogo</footer>
<script src="{{ asset('js/agendadent.js') }}?v={{ filemtime(public_path('js/agendadent.js')) }}" defer></script>
</body>
</html>
