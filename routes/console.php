<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Schedule::command('lms:sync-notifications')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('lms:prune-api-metrics')->daily();

Artisan::command('lms:prune-api-metrics', function (): void {
    $deleted = DB::table('student_api_metrics')->where('day', '<', today()->subDays(29)->toDateString())->delete();
    $this->info('Agregat API kedaluwarsa dihapus: '.$deleted);
})->purpose('Pertahankan agregat API untuk 30 hari kalender terakhir');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
