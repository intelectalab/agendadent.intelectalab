<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('titulo', 'AgendaDent') · AgendaDent</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/agendadent.css') }}?v={{ filemtime(public_path('css/agendadent.css')) }}">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%230b9488'/%3E%3Cpath d='M11 7c-2.6 0-4.5 2-4.5 4.6 0 2.2.9 3.7 1.7 5.5.8 1.9 1 4 1.5 6.2.3 1.7 1 3.5 2.2 3.5 1.5 0 1.8-2.5 2.2-4.4.3-1.4 1-2.2 2.4-2.2s2.1.8 2.4 2.2c.4 1.9.7 4.4 2.2 4.4 1.2 0 1.9-1.8 2.2-3.5.4-2.2.7-4.3 1.5-6.2.8-1.8 1.7-3.3 1.7-5.5C25.5 9 23.6 7 21 7c-2.1 0-3.3 1.1-5 1.1S13.1 7 11 7Z' fill='white'/%3E%3C/svg%3E">
    @stack('cabeza')
</head>
<body @auth data-usuario="{{ \Illuminate\Support\Str::of(auth()->user()->nombre)->explode(' ')->reject(fn ($p) => str_ends_with($p, '.'))->first() }}" @endauth>
@include('partes.cargador')
@auth
    @php
        $um = auth()->user();
        $iniciales = \Illuminate\Support\Str::of($um->nombre)->explode(' ')->reject(fn ($p) => str_ends_with($p, '.'))->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->join('');
        $empresaMenu = $um->empresa->nombre_comercial ?? $um->empresa->razon_social;
        $enlaces = [
            ['Operación', [
                ['inicio', 'Inicio', route('inicio'), request()->routeIs('inicio'), true],
                ['agenda', 'Agenda', route('agenda.index'), request()->is('agenda*'), $um->tienePermiso('ver_agenda')],
                ['pacientes', 'Pacientes', route('pacientes.index'), request()->is('pacientes*', 'atenciones*', 'planes*', 'recetas*'), $um->tienePermiso('ver_pacientes')],
                ['controles', 'Ortodoncia', route('ortodoncia.index'), request()->is('ortodoncia*'), $um->tienePermiso('ver_historia_clinica') && $um->profesional()],
                ['controles', 'Controles', route('controles.index'), request()->is('controles*'), $um->tienePermiso('gestionar_controles')],
                ['esterilizacion', 'Esterilización', route('esterilizacion.index'), request()->is('esterilizacion*'), $um->tienePermiso('gestionar_esterilizacion')],
                ['laboratorio', 'Laboratorio', route('laboratorio.index'), request()->is('laboratorio*'), $um->tienePermiso('gestionar_laboratorio')],
                ['agenda', 'Solicitudes de cita', route('solicitudes.index'), request()->is('solicitudes-cita*'), $um->tienePermiso('gestionar_citas')],
                ['agenda', 'Lista de espera', route('lista-espera.index'), request()->is('lista-espera*'), $um->tienePermiso('gestionar_citas')],
                ['controles', 'Campañas', route('campanias.index'), request()->is('campanias*'), $um->tienePermiso('gestionar_campanias')],
                ['inventario', 'Inventario', route('inventario.index'), request()->is('inventario*'), $um->tienePermiso('gestionar_inventario')],
                ['caja', 'Caja', route('caja.index'), request()->is('caja*', 'pagos*'), $um->tienePermiso('abrir_cerrar_caja')],
                ['caja', 'Cierres de caja', route('caja.historial'), request()->is('caja*'), ! $um->tienePermiso('abrir_cerrar_caja') && $um->tienePermiso('ver_cierres_caja')],
            ]],
            ['Gestión', [
                ['tablero', 'Dashboard', route('dashboard'), request()->routeIs('dashboard'), $um->tienePermiso('ver_dashboard')],
                ['reportes', 'Reportes', route('reportes.index'), request()->is('reportes*'), $um->tienePermiso('ver_reportes')],
                ['caja', 'Comisiones', route('comisiones.index'), request()->is('comisiones*'), $um->tienePermiso('ver_comisiones')],
                ['caja', 'Mis comisiones', route('comisiones.mias'), request()->is('mis-comisiones'), ! $um->tienePermiso('ver_comisiones') && $um->profesional()?->es_asociado],
                ['gastos', 'Gastos', route('gastos.index'), request()->is('gastos*'), $um->tienePermiso('ver_gastos')],
                ['servicios', 'Formularios', route('formularios.index'), request()->is('formularios*'), $um->tienePermiso('gestionar_formularios')],
                ['servicios', 'Servicios y precios', route('servicios.index'), request()->is('servicios*', 'plantillas-consentimiento*'), $um->tienePermiso('gestionar_servicios')],
                ['servicios', 'Campos propios', route('campos.index'), request()->is('campos-propios*'), $um->tienePermiso('gestionar_campos')],
                ['caja', 'Aranceles y convenios', route('convenios.index'), request()->is('aranceles*'), $um->tienePermiso('gestionar_servicios')],
                ['usuarios', 'Usuarios', route('usuarios.index'), request()->is('usuarios*'), $um->tienePermiso('gestionar_usuarios')],
                ['escudo', 'Suscripción', route('suscripcion.index'), request()->is('suscripcion*'), $um->tienePermiso('gestionar_usuarios')],
                ['auditoria', 'Auditoría', route('auditoria.index'), request()->is('auditoria*'), $um->tienePermiso('ver_auditoria_accesos')],
            ]],
        ];
    @endphp
    <div class="app">
        <aside class="lateral" id="lateral">
            <a class="marca" href="{{ route('inicio') }}"><span class="logo-icono">@include('partes.icono', ['n' => 'diente'])</span><span class="nombre">Agenda<b>Dent</b></span></a>
            <div class="clinica"><strong>{{ $empresaMenu }}</strong>{{ \App\Support\SedeActiva::obtener()?->nombre }}</div>
            <button type="button" class="abrir-buscador" data-abrir-buscador>@include('partes.icono', ['n' => 'buscar'])<span>Buscar</span><kbd>Ctrl K</kbd></button>
            <nav aria-label="Menú principal">
                @foreach ($enlaces as [$grupo, $items])
                    @php $visibles = array_filter($items, fn ($i) => $i[4]); @endphp
                    @if ($visibles)
                        <div class="grupo">{{ $grupo }}</div>
                        @foreach ($visibles as [$icono, $texto, $url, $activo])
                            <a href="{{ $url }}" @class(['activo' => $activo]) @if ($activo) aria-current="page" @endif>@include('partes.icono', ['n' => $icono]){{ $texto }}</a>
                        @endforeach
                    @endif
                @endforeach
            </nav>
            <div class="pie">
                <span class="avatar">{{ $iniciales }}</span>
                <a class="quien" href="{{ route('cuenta.index') }}" title="Mi cuenta"><strong>{{ $um->nombre }}</strong><span>{{ $um->nombreRoles() }}</span></a>
                <form method="post" action="{{ route('salir') }}" data-confirmar-salida>@csrf<button type="submit" title="Cerrar sesión" aria-label="Cerrar sesión">@include('partes.icono', ['n' => 'salir'])</button></form>
            </div>
        </aside>
        <div class="velo" data-cerrar-menu></div>
        <div class="contenido">
            <div class="barra-movil">
                <button type="button" data-abrir-menu aria-label="Abrir menú">@include('partes.icono', ['n' => 'menu'])</button>
                <a class="marca" href="{{ route('inicio') }}">Agenda<span>Dent</span></a>
                <button type="button" class="buscar-movil" data-abrir-buscador aria-label="Buscar">@include('partes.icono', ['n' => 'buscar'])</button>
            </div>
            <header class="barra-superior">
                <button type="button" class="bs-buscar" data-abrir-buscador>@include('partes.icono', ['n' => 'buscar'])<span>Buscar paciente, cita o pantalla…</span><kbd>Ctrl K</kbd></button>
                <div class="bs-fecha">@include('partes.icono', ['n' => 'agenda'])<span>{{ ucfirst(now(config('agendadent.zona_horaria'))->locale('es')->isoFormat('dddd D [de] MMMM')) }}</span></div>
                <div class="bs-sede">@include('partes.icono', ['n' => 'inicio'])<span>{{ $empresaMenu }}</span></div>
                <a class="bs-usuario" href="{{ route('cuenta.index') }}" title="Mi cuenta"><span class="avatar">{{ $iniciales }}</span><span><strong>{{ $um->nombre }}</strong><small>{{ $um->nombreRoles() }}</small></span></a>
            </header>
            <div class="carga-pagina" aria-hidden="true"><div class="cp-caja"><span class="cp-orbita"><i></i><i></i><i></i></span><span class="cp-diente">@include('partes.icono', ['n' => 'diente'])</span></div><strong>Cargando</strong><span class="cp-linea"><b></b></span></div>
            <main class="animar">
                @if ($errors->has('cuota'))<div class="error-caja">{{ $errors->first('cuota') }}</div>@endif
                @if ($um->tienePermiso('gestionar_usuarios') && ($agotadas = \App\Domain\Acceso\Modelos\CuotaUso::where('periodo', \App\Domain\Acceso\Acciones\ControlarCuota::periodo())->whereNotNull('agotada_avisada_en')->count()))
                    <div class="aviso-adelanto">{{ $agotadas === 1 ? 'Un profesional con licencia temporal agotó' : $agotadas.' profesionales con licencia temporal agotaron' }} su cuota de este mes. <a href="{{ route('suscripcion.index') }}">Ver suscripción</a></div>
                @endif
                @yield('contenido')
            </main>
        </div>
    </div>
    <div class="paleta" hidden data-url="{{ route('buscar') }}">
        <div class="paleta-velo" data-cerrar-paleta></div>
        <div class="paleta-caja" role="dialog" aria-label="Buscador rápido">
            <div class="paleta-entrada">@include('partes.icono', ['n' => 'buscar'])<input type="search" placeholder="Buscar paciente por nombre, DNI o historia, o ir a una pantalla" autocomplete="off" aria-label="Buscar"><kbd>Esc</kbd></div>
            <div class="paleta-resultados" role="listbox"></div>
            <div class="paleta-pie"><span><kbd>↑</kbd><kbd>↓</kbd> moverse</span><span><kbd>Enter</kbd> abrir</span><span><kbd>Ctrl</kbd><kbd>K</kbd> abrir o cerrar</span></div>
        </div>
        @foreach (['inicio', 'agenda', 'pacientes', 'caja', 'reportes', 'servicios', 'firma', 'usuarios', 'auditoria', 'escudo', 'flecha', 'gastos', 'inventario', 'tablero', 'controles'] as $ic)
            <template data-icono="{{ $ic }}">@include('partes.icono', ['n' => $ic])</template>
        @endforeach
    </div>
@else
    @hasSection('pantalla')
        @yield('pantalla')
    @else
        <div class="contenido" style="margin-left:0"><main class="animar">@yield('contenido')</main></div>
    @endif
@endauth

@if (session('exito') || session('ok'))
    <div class="avisos" role="status">
        <div class="aviso-flotante"><span class="icono-ok">@include('partes.icono', ['n' => 'ok'])</span><span>{{ session('exito') ?? session('ok') }}</span><button type="button" aria-label="Cerrar" data-cerrar-aviso>×</button></div>
    </div>
@endif
<script src="{{ asset('js/agendadent.js') }}?v={{ filemtime(public_path('js/agendadent.js')) }}" defer></script>
</body>
</html>
