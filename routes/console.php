<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('demand:project-clusters')->hourly()->withoutOverlapping();
// Rattrapage des alertes « retour en stock » (les changements faits depuis l'admin partent tout de suite).
Schedule::command('stock-alerts:sweep')->hourly()->withoutOverlapping();
