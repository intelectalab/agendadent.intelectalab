<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('titulo', 'Pacientes') · AgendaDent</title>
    <style>
        :root { --tinta:#14232b; --suave:#5b6b73; --linea:#dfe5e8; --fondo:#f4f7f8; --marca:#0e7c74; --marca-osc:#0a5f59; --aviso:#fff6db; --aviso-borde:#e8c766; --ok:#e6f4f1; --error:#b3261e; }
        * { box-sizing: border-box; }
        body { margin:0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color:var(--tinta); background:var(--fondo); font-size:15px; }
        header { background:#fff; border-bottom:1px solid var(--linea); }
        .barra { max-width:1100px; margin:0 auto; padding:14px 24px; display:flex; align-items:center; gap:24px; }
        .logo { font-weight:700; font-size:19px; letter-spacing:-.3px; }
        .logo span { color:var(--marca); }
        nav a { color:var(--suave); text-decoration:none; font-weight:500; }
        nav a.activo { color:var(--tinta); }
        .usuario { margin-left:auto; display:flex; align-items:center; gap:14px; }
        .quien { text-align:right; line-height:1.25; }
        .quien strong { display:block; font-size:14px; }
        .quien span { font-size:12px; color:var(--suave); }
        nav { display:flex; gap:18px; }
        .boton.chico { padding:6px 12px; font-size:13px; }
        .boton.peligro { background:#fff; color:var(--error); border:1px solid #e8b4b0; }
        .error-caja { background:#fdecea; border:1px solid #f1c0bb; color:var(--error); padding:12px 16px; border-radius:10px; margin-bottom:18px; }
        .migas { font-size:13px; color:var(--suave); margin-bottom:8px; }
        .migas a { color:var(--suave); }
        .rejilla { display:grid; grid-template-columns: 320px 1fr; gap:20px; align-items:start; }
        .datos { padding:20px; }
        .datos dt { font-size:12px; text-transform:uppercase; letter-spacing:.5px; color:var(--suave); margin-top:14px; }
        .datos dt:first-child { margin-top:0; }
        .datos dd { margin:3px 0 0; }
        .titulo-tarjeta { display:flex; align-items:center; gap:12px; padding:16px 20px; border-bottom:1px solid var(--linea); }
        .titulo-tarjeta h2 { font-size:16px; margin:0; }
        .bloqueado { padding:36px 28px; text-align:center; color:var(--suave); }
        .bloqueado strong { display:block; color:var(--tinta); font-size:16px; margin-bottom:6px; }
        .candado { font-size:28px; margin-bottom:8px; }
        a.fila { color:inherit; text-decoration:none; }
        tr.enlace:hover td { background:#f8fbfb; cursor:pointer; }
        .etiqueta.borrador { background:#fff3d6; color:#8a5a00; }
        .etiqueta.firmada { background:#e3eefc; color:#1d4f91; }
        .acto { padding:24px; }
        .acto h3 { font-size:12px; text-transform:uppercase; letter-spacing:.5px; color:var(--suave); margin:22px 0 6px; }
        .acto h3:first-child { margin-top:0; }
        .acto p { margin:0; white-space:pre-line; line-height:1.5; }
        .sello { margin:0 24px 24px; padding:14px 16px; border-radius:10px; background:#f3f7fd; border:1px solid #d4e2f7; font-size:13px; color:#1d4f91; }
        .sello code { font-size:12px; word-break:break-all; color:#33415c; }
        .nota { margin:0 24px 20px; padding:12px 16px; border-radius:10px; background:#fff6db; border:1px solid var(--aviso-borde); font-size:14px; }
        textarea { width:100%; min-height:90px; padding:9px 12px; border:1px solid var(--linea); border-radius:8px; font:inherit; resize:vertical; }
        .campo.ancho { grid-column:1/-1; }
        .login { max-width:420px; margin:60px auto; }
        .login form { padding:28px; display:grid; gap:16px; }
        .cuentas { margin-top:18px; font-size:13px; }
        .cuentas table td, .cuentas table th { padding:8px 12px; }
        @media (max-width:860px) { .rejilla { grid-template-columns:1fr; } }
        .demo { background:var(--aviso); border-bottom:1px solid var(--aviso-borde); font-size:13px; }
        .demo div { max-width:1100px; margin:0 auto; padding:7px 24px; }
        main { max-width:1100px; margin:0 auto; padding:28px 24px 60px; }
        h1 { font-size:24px; margin:0; letter-spacing:-.3px; }
        .encabezado { display:flex; align-items:center; gap:16px; margin-bottom:20px; }
        .encabezado .sub { color:var(--suave); font-size:14px; }
        .boton { display:inline-block; background:var(--marca); color:#fff; border:0; border-radius:8px; padding:10px 16px; font:inherit; font-weight:600; text-decoration:none; cursor:pointer; }
        .boton:hover { background:var(--marca-osc); }
        .boton.sec { background:#fff; color:var(--tinta); border:1px solid var(--linea); }
        .derecha { margin-left:auto; }
        .tarjeta { background:#fff; border:1px solid var(--linea); border-radius:12px; }
        table { width:100%; border-collapse:collapse; }
        th { text-align:left; font-size:12px; text-transform:uppercase; letter-spacing:.5px; color:var(--suave); font-weight:600; padding:12px 16px; border-bottom:1px solid var(--linea); }
        td { padding:13px 16px; border-bottom:1px solid var(--linea); }
        tr:last-child td { border-bottom:0; }
        .mono { font-variant-numeric: tabular-nums; }
        .etiqueta { display:inline-block; font-size:12px; padding:2px 8px; border-radius:999px; background:var(--ok); color:var(--marca-osc); }
        .etiqueta.gris { background:#eef1f2; color:var(--suave); }
        .buscador { display:flex; gap:8px; padding:14px 16px; border-bottom:1px solid var(--linea); }
        input, select { font:inherit; }
        .buscador input { flex:1; padding:9px 12px; border:1px solid var(--linea); border-radius:8px; }
        .vacio { padding:40px; text-align:center; color:var(--suave); }
        .exito { background:var(--ok); border:1px solid #b9ded6; color:var(--marca-osc); padding:12px 16px; border-radius:10px; margin-bottom:18px; }
        form.ficha { padding:24px; display:grid; grid-template-columns:1fr 1fr; gap:18px 20px; }
        .campo label { display:block; font-size:13px; font-weight:600; margin-bottom:6px; }
        .campo input, .campo select { width:100%; padding:9px 12px; border:1px solid var(--linea); border-radius:8px; background:#fff; }
        .campo .error { color:var(--error); font-size:13px; margin-top:5px; }
        .campo.invalido input, .campo.invalido select { border-color:var(--error); }
        .seccion { grid-column:1/-1; font-size:13px; font-weight:700; text-transform:uppercase; letter-spacing:.5px; color:var(--suave); border-top:1px solid var(--linea); padding-top:16px; margin-top:4px; }
        .seccion.primera { border-top:0; padding-top:0; margin-top:0; }
        .ayuda { font-size:13px; color:var(--suave); grid-column:1/-1; margin-top:-8px; }
        .acciones { grid-column:1/-1; display:flex; gap:10px; justify-content:flex-end; border-top:1px solid var(--linea); padding-top:18px; }
        @media (max-width:700px) { form.ficha { grid-template-columns:1fr; } .barra { flex-wrap:wrap; } .ocultar-movil { display:none; } .quien { display:none; } }
    </style>
</head>
<body>
<header>
    <div class="barra">
        <div class="logo">Agenda<span>Dent</span></div>
        @auth
            <nav>
                @if (auth()->user()->tienePermiso('ver_pacientes'))
                    <a href="{{ route('pacientes.index') }}" @class(['activo' => request()->is('pacientes*', 'atenciones*')])>Pacientes</a>
                @endif
                @if (auth()->user()->tienePermiso('ver_auditoria_accesos'))
                    <a href="{{ route('auditoria.index') }}" @class(['activo' => request()->is('auditoria*')])>Auditoría</a>
                @endif
            </nav>
            <div class="usuario">
                <div class="quien">
                    <strong>{{ auth()->user()->nombre }}</strong>
                    <span>{{ auth()->user()->nombreRoles() }} · {{ auth()->user()->empresa->nombre_comercial ?? auth()->user()->empresa->razon_social }}</span>
                </div>
                <form method="post" action="{{ route('salir') }}">@csrf<button class="boton sec chico" type="submit">Salir</button></form>
            </div>
        @endauth
    </div>
</header>
@if (app()->environment('local'))
    <div class="demo"><div><strong>Entorno de demostración.</strong> Clínicas, pacientes y profesionales ficticios. La firma digital es simulada y no tiene valor legal.</div></div>
@endif
<main>
    @if (session('exito'))
        <div class="exito">{{ session('exito') }}</div>
    @endif
    @yield('contenido')
</main>
</body>
</html>
