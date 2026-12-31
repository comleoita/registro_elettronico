<?php

use App\Services\ImmaginiTesto;
use App\Services\MessaggiSito;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Lavori automatici: basta eseguire "php artisan schedule:run" ogni minuto.
 * La coda si svuota da qui, quindi non serve tenere acceso un altro programma.
 */
Schedule::command('registro:notifiche')->everyMinute()->withoutOverlapping(10);
Schedule::command('registro:corsi')->everyMinute()->withoutOverlapping(10);
Schedule::command('registro:elezioni')->everyMinute()->withoutOverlapping(10);
Schedule::command('queue:work --stop-when-empty --max-time=50')->everyMinute()->withoutOverlapping(5);
Schedule::command('registro:notifiche --pulizia')->dailyAt('03:30');
Schedule::command('registro:protocollo')->dailyAt('00:20')->withoutOverlapping(60);
Schedule::command('registro:protocollo --posta')->everyTenMinutes()->withoutOverlapping(20);
Schedule::command('registro:google')->dailyAt('02:30')->withoutOverlapping(60);
Schedule::command('registro:identita controlla')->weeklyOn(1, '04:10')->withoutOverlapping(60);
Schedule::call(fn () => app(ImmaginiTesto::class)->pulisci())->dailyAt('03:40');
Schedule::call(fn () => app(MessaggiSito::class)->pulisci())->dailyAt('03:50');
Schedule::command('registro:scuola-lavoro')->dailyAt('05:20')->withoutOverlapping(60);
Schedule::command('registro:accesso-atti')->dailyAt('07:00')->withoutOverlapping(30);
Schedule::command('registro:erasmus')->dailyAt('06:10')->withoutOverlapping(60);
Schedule::command('registro:libri')->hourlyAt(25)->withoutOverlapping(30);
Schedule::command('registro:importa-lampschool')->everyMinute()->withoutOverlapping(60);
Schedule::command('registro:importa-sito')->everyMinute()->withoutOverlapping(10);
