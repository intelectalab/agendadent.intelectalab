<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>AgendaDent · Software para clínicas dentales</title>
    <meta name="description" content="Agenda por sillón, historia clínica firmada, planes de tratamiento, caja, inventario y portal del paciente en un solo sistema para clínicas dentales.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/agendadent.css') }}?v={{ filemtime(public_path('css/agendadent.css')) }}">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%230b9488'/%3E%3Cpath d='M11 7c-2.6 0-4.5 2-4.5 4.6 0 2.2.9 3.7 1.7 5.5.8 1.9 1 4 1.5 6.2.3 1.7 1 3.5 2.2 3.5 1.5 0 1.8-2.5 2.2-4.4.3-1.4 1-2.2 2.4-2.2s2.1.8 2.4 2.2c.4 1.9.7 4.4 2.2 4.4 1.2 0 1.9-1.8 2.2-3.5.4-2.2.7-4.3 1.5-6.2.8-1.8 1.7-3.3 1.7-5.5C25.5 9 23.6 7 21 7c-2.1 0-3.3 1.1-5 1.1S13.1 7 11 7Z' fill='white'/%3E%3C/svg%3E">
</head>
@php
    $contacto = config('agendadent.contacto_comercial');
    $enlaceContacto = $contacto ? 'mailto:'.$contacto.'?subject='.rawurlencode('Quiero conocer AgendaDent') : null;
    $modulos = [
        ['agenda', 'Agenda por sillón', 'Citas por sede, sillón y doctor sin cruces. Lista de espera que sugiere pacientes cuando se libera un horario.'],
        ['firma', 'Historia clínica', 'Odontograma, periodontograma, endodoncia, ortodoncia, implantes y estética. Cada atención se firma y ya no se altera.'],
        ['servicios', 'Planes de tratamiento', 'Presupuestos con alternativas, aranceles por convenio y aviso cuando el avance clínico supera a lo pagado.'],
        ['caja', 'Caja y cobranza', 'Cuotas, pagos, cierre de caja con arqueo, gastos y comisiones por profesional.'],
        ['inventario', 'Inventario', 'Almacenes por sede y gabinete, lotes con vencimiento, transferencias y descuento de insumos por procedimiento.'],
        ['laboratorio', 'Laboratorio y esterilización', 'Órdenes al laboratorio con su historial y trazabilidad de los ciclos de esterilización.'],
        ['controles', 'Controles y WhatsApp', 'Recordatorios de citas y controles. Campañas solo a quien dio su consentimiento, sin datos clínicos.'],
        ['tablero', 'Dashboard y reportes', 'Producción contra cobranza, ocupación de sillones, embudo de presupuestos y cobranza esperada.'],
    ];
@endphp
<body class="comercial">
@include('partes.cargador')
    <header class="com-barra">
        <a class="com-marca" href="{{ route('comercial') }}"><span class="logo-icono">@include('partes.icono', ['n' => 'diente'])</span><span>Agenda<b>Dent</b></span></a>
        <nav class="com-nav">
            <a href="#modulos">Módulos</a>
            <a href="#pacientes">Pacientes</a>
            <a href="#seguridad">Seguridad</a>
            <a href="#planes">Planes</a>
        </nav>
        <a class="boton sec" href="{{ route('login') }}">Ingresar</a>
    </header>

    <section class="com-hero">
        <span class="orbe a"></span><span class="orbe b"></span><span class="rejilla-deco"></span>
        <div class="com-hero-texto">
            <span class="com-sello">Hecho para clínicas dentales del Perú</span>
            <h1>La clínica dental, <em>en orden</em> de la cita al cobro.</h1>
            <p>AgendaDent reúne la agenda, la historia clínica, los planes de tratamiento, la caja y el inventario en un solo sistema. Cada clínica trabaja aislada de las demás y cada persona ve solo lo que le toca.</p>
            <div class="com-acciones">
                @if ($enlaceContacto)<a class="boton" href="{{ $enlaceContacto }}">Solicitar una demostración</a>@endif
                <a @class(['boton', 'sec' => (bool) $enlaceContacto]) href="{{ route('login') }}">Ingresar al sistema</a>
            </div>
        </div>
        <ul class="com-hero-lista">
            <li><i>@include('partes.icono', ['n' => 'agenda'])</i>Agenda sin cruces por sillón ni por doctor</li>
            <li><i>@include('partes.icono', ['n' => 'firma'])</i>Historia clínica firmada que nadie puede alterar</li>
            <li><i>@include('partes.icono', ['n' => 'caja'])</i>Cuotas, pagos y cierre de caja con arqueo</li>
            <li><i>@include('partes.icono', ['n' => 'escudo'])</i>Roles, segundo factor y auditoría de accesos</li>
        </ul>
    </section>

    <section class="com-seccion" id="modulos">
        <h2>Todo el día de la clínica en un solo lugar</h2>
        <p class="com-intro">Desde que el paciente pide su cita hasta que paga su última cuota.</p>
        <div class="com-rejilla">
            @foreach ($modulos as [$icono, $titulo, $texto])
                <article class="com-tarjeta">
                    <i>@include('partes.icono', ['n' => $icono])</i>
                    <h3>{{ $titulo }}</h3>
                    <p>{{ $texto }}</p>
                </article>
            @endforeach
        </div>
    </section>

    <section class="com-seccion com-banda" id="pacientes">
        <div>
            <h2>Un portal para tus pacientes</h2>
            <p class="com-intro">Cada paciente entra con su propia cuenta para ver sus próximas citas y su estado de cuenta, pedir una cita y llenar su ficha antes de llegar. Sus datos clínicos los sigue viendo solo su odontólogo.</p>
        </div>
        <ul class="com-checks">
            <li>Solicitud de citas en línea</li>
            <li>Su ficha y formularios desde el celular</li>
            <li>Constancias de pago descargables</li>
            <li>Recordatorios según la preferencia de contacto de cada paciente</li>
        </ul>
    </section>

    <section class="com-seccion" id="seguridad">
        <h2>Pensado para datos de salud</h2>
        <div class="com-rejilla tres">
            <article class="com-tarjeta"><i>@include('partes.icono', ['n' => 'escudo'])</i><h3>Cada clínica aislada</h3><p>La información de una clínica nunca aparece en otra. La regla vive en la base de datos, no solo en las pantallas.</p></article>
            <article class="com-tarjeta"><i>@include('partes.icono', ['n' => 'auditoria'])</i><h3>Auditoría de accesos</h3><p>Queda registrado quién abrió cada historia clínica y cuándo. Una atención firmada ya no se edita: se corrige con un registro nuevo.</p></article>
            <article class="com-tarjeta"><i>@include('partes.icono', ['n' => 'usuarios'])</i><h3>Permisos por rol</h3><p>Titular, asociado, recepción, asistente y administrador, cada uno con sus permisos y con segundo factor para los roles clínicos.</p></article>
        </div>
    </section>

    <section class="com-seccion" id="planes">
        <h2>Un plan para cada tamaño</h2>
        <p class="com-intro">Los precios se coordinan con cada clínica.</p>
        <div class="com-rejilla tres">
            <article class="com-tarjeta com-plan"><h3>Consultorio</h3><p>Para el odontólogo que atiende solo o con un asistente.</p></article>
            <article class="com-tarjeta com-plan destacado"><h3>Clínica</h3><p>Para equipos con varios profesionales, recepción y caja en una sede.</p></article>
            <article class="com-tarjeta com-plan"><h3>Multisede</h3><p>Para clínicas con varias sedes, cada una con su agenda, caja y almacén.</p></article>
        </div>
        @if ($enlaceContacto)<p class="com-centro"><a class="boton" href="{{ $enlaceContacto }}">Conversemos</a></p>@endif
    </section>

    <footer class="com-pie">
        <span>© {{ date('Y') }} GRUPO DE SOLUCIONES CREATIVAS · AgendaDent</span>
        <a href="{{ route('login') }}">Ingresar al sistema</a>
    </footer>
<script src="{{ asset('js/agendadent.js') }}?v={{ filemtime(public_path('js/agendadent.js')) }}" defer></script>
</body>
</html>
