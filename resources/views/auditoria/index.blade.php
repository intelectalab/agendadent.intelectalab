@extends('layout')

@section('titulo', 'Auditoría de accesos')

@section('contenido')
    <div class="encabezado">
        <div>
            <h1>Auditoría de accesos</h1>
            <div class="sub">Quién abrió qué historia clínica y cuándo. Este registro no se puede editar ni borrar. Muestra los últimos 200.</div>
        </div>
    </div>
    <div class="tarjeta">
        @if ($registros->isEmpty())
            <div class="vacio">Todavía no hay accesos registrados.</div>
        @else
            <table>
                <thead><tr><th>Fecha y hora</th><th>Usuario</th><th>Acción</th><th>Paciente</th><th class="ocultar-movil">IP</th></tr></thead>
                <tbody>
                @php
                    $acciones = ['ver_historia_clinica' => 'Abrió la historia clínica', 'ver_atencion' => 'Vio una atención', 'registrar_atencion' => 'Registró una atención', 'firmar_atencion' => 'Firmó una atención', 'corregir_atencion' => 'Inició una corrección'];
                @endphp
                @foreach ($registros as $r)
                    <tr>
                        <td class="mono">{{ \Illuminate\Support\Carbon::parse($r->ocurrido_en)->timezone('America/Lima')->format('d/m/Y H:i:s') }}</td>
                        <td>{{ $r->usuario ?? '—' }}</td>
                        <td>{{ $acciones[$r->accion] ?? $r->accion }}</td>
                        <td>{{ $r->apellido_paterno ? $r->apellido_paterno.', '.$r->nombres : '—' }}</td>
                        <td class="ocultar-movil mono">{{ $r->ip }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
