<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Copia de seguridad diaria. En el servidor necesita el cron de Laravel:
// * * * * * cd /ruta/agendadent && php artisan schedule:run >> /dev/null 2>&1
Schedule::command('agendadent:respaldo')->dailyAt(config('agendadent.respaldos.hora'))
    ->timezone(config('agendadent.zona_horaria'))->withoutOverlapping()->onOneServer();

// Recordatorios por WhatsApp (simulados mientras no haya credenciales de Meta).
Schedule::command('agendadent:recordatorios')->dailyAt(config('agendadent.whatsapp.hora_envio'))
    ->timezone(config('agendadent.zona_horaria'))->withoutOverlapping()->onOneServer();
