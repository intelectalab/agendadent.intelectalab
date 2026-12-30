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
