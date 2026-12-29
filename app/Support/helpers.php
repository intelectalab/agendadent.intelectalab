<?php

if (! function_exists('soles')) {
    /** Monto con símbolo de moneda y dos decimales: «S/ 1,250.00». */
    function soles(float|int|string|null $monto): string
    {
        return config('agendadent.moneda', 'S/').' '.number_format((float) $monto, 2, '.', ',');
    }
}

if (! function_exists('hora_local')) {
    /** Fecha y hora en la zona de la clínica. */
    function hora_local(?\DateTimeInterface $momento, string $formato = 'd/m/Y H:i'): string
    {
        return $momento ? \Illuminate\Support\Carbon::instance($momento)->timezone(config('agendadent.zona_horaria'))->format($formato) : '';
    }
}
