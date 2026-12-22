<?php

use App\Models\SesionMesa;
use Illuminate\Support\Facades\Schedule;

/*
| Tarea programada: caducar sesiones de mesa vencidas (§8).
| Se ejecuta desde el scheduler (cron `schedule:run` en cPanel, §15).
| Sin tenant en contexto → el scope no filtra: opera sobre todos los tenants.
*/
Schedule::call(function () {
    SesionMesa::where('estado', 'activa')
        ->whereNotNull('expira_at')
        ->where('expira_at', '<', now())
        ->update(['estado' => 'expirada']);
})->everyFifteenMinutes()->name('caducar-sesiones-mesa')->withoutOverlapping();
