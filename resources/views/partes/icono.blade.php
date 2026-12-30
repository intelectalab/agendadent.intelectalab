@php
    $trazos = [
        'diente' => '<path d="M7 3c-2.2 0-4 1.8-4 4.2 0 2 .8 3.4 1.5 5 .7 1.7.9 3.6 1.3 5.6.3 1.6.9 3.2 2 3.2 1.4 0 1.6-2.3 2-4 .3-1.3.9-2 2.2-2s1.9.7 2.2 2c.4 1.7.6 4 2 4 1.1 0 1.7-1.6 2-3.2.4-2 .6-3.9 1.3-5.6.7-1.6 1.5-3 1.5-5C21 4.8 19.2 3 17 3c-1.9 0-3 1-5 1S8.9 3 7 3Z"/>',
        'laboratorio' => '<path d="M9 3h6M10 3v6L4.5 18.5A1.7 1.7 0 0 0 6 21h12a1.7 1.7 0 0 0 1.5-2.5L14 9V3"/><path d="M7 15h10"/>',
        'esterilizacion' => '<rect x="3" y="6" width="18" height="13" rx="2.5"/><circle cx="12" cy="12.5" r="3.5"/><path d="M7 3.5v2.5M12 3.5v2.5M17 3.5v2.5"/>',
        'buscar' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
        'flecha' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'gastos' => '<path d="M4 4h16v16l-3-2-3 2-2-2-2 2-3-2-3 2z"/><path d="M8 9h8M8 13h5"/>',
        'inventario' => '<path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z"/><path d="m3 7.5 9 4.5 9-4.5M12 12v9"/>',
        'tablero' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'controles' => '<path d="M12 8v4l3 2"/><circle cx="12" cy="12" r="9"/>',
        'inicio' => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1V9.5"/>',
        'agenda' => '<rect x="3" y="4.5" width="18" height="16.5" rx="2.5"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4"/><path d="M7.5 13.5h3M7.5 17h3M13.5 13.5h3"/>',
        'pacientes' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.4 3.2-5.5 6.5-5.5s5.9 2.1 6.5 5.5"/><path d="M16 4.8a3.5 3.5 0 0 1 0 6.4M18.5 14.8c1.6.8 2.7 2.6 3 5.2"/>',
        'caja' => '<rect x="2.5" y="6" width="19" height="13" rx="2.5"/><path d="M2.5 10h19"/><path d="M6.5 15h4"/>',
        'servicios' => '<path d="M4 6h16M4 12h16M4 18h10"/><circle cx="19" cy="18" r="2"/>',
        'reportes' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'usuarios' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c.8-4 4-6.5 8-6.5s7.2 2.5 8 6.5"/><path d="m17.5 3.5 1 1 2-2"/>',
        'auditoria' => '<path d="M12 2.5 4 5.5v6c0 4.8 3.4 8.6 8 10 4.6-1.4 8-5.2 8-10v-6l-8-3Z"/><path d="m8.5 12 2.5 2.5 4.5-5"/>',
        'salir' => '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/><path d="M10 16.5 14.5 12 10 7.5M14.5 12H3.5"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'ok' => '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
        'escudo' => '<path d="M12 2.5 4 5.5v6c0 4.8 3.4 8.6 8 10 4.6-1.4 8-5.2 8-10v-6l-8-3Z"/>',
        'firma' => '<path d="M3 17c3-1 4-6 6-6s1 5 3 5 3-3 5-3 2 2 4 2"/><path d="M3 21h18"/>',
        'chispa' => '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M5.6 5.6l2.8 2.8M15.6 15.6l2.8 2.8M5.6 18.4l2.8-2.8M15.6 8.4l2.8-2.8"/>',
    ];
@endphp
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $trazos[$n] ?? '' !!}</svg>
