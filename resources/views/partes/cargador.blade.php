{{-- Pantalla de carga: la primera vez en la pestaña, el logo; después, solo la barra de arriba. --}}
<div class="cargador" aria-hidden="true">
    <div class="cargador-centro">
        <span class="cargador-anillo"></span>
        <span class="cargador-logo">@include('partes.icono', ['n' => 'diente'])</span>
    </div>
    <div class="cargador-nombre">Agenda<b>Dent</b></div>
    <div class="cargador-puntos"><i></i><i></i><i></i></div>
</div>
<div class="barra-progreso" aria-hidden="true"></div>
<script>try { if (sessionStorage.getItem('ad-cargado')) document.documentElement.classList.add('ya-cargo'); sessionStorage.setItem('ad-cargado', '1'); } catch (e) {}</script>
