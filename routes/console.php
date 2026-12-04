<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('tes:schedule')->everyMinute();

// Melengkapi jatah periode berjalan & periode depan; tanggal yang terlewat ikut tersusul
Schedule::command('cuti:isi-jatah')
    ->dailyAt('00:01')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/jatah-cuti.log'));
Schedule::command('app:emailterlambat')
    ->dailyAt('12:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/email-terlambat.log'));
