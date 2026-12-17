<?php

use Illuminate\Support\Facades\Schedule;

// All notification timing is Port Moresby wall-clock time (also the app
// timezone) — set explicitly here so a future timezone change can't
// silently shift these.
Schedule::command('events:notify-today')
    ->dailyAt('08:00')
    ->timezone('Pacific/Port_Moresby');

Schedule::command('gym:notify-upcoming')
    ->everyFiveMinutes()
    ->timezone('Pacific/Port_Moresby');

Schedule::command('clinic:notify-upcoming')
    ->everyFiveMinutes()
    ->timezone('Pacific/Port_Moresby');

Schedule::command('clinic:prompt-status')
    ->everyFifteenMinutes()
    ->timezone('Pacific/Port_Moresby');

// Testing PDFs wait in private storage for their 5-minute signed link; clear them hourly.
Schedule::command('testing:prune-reports')
    ->hourly()
    ->timezone('Pacific/Port_Moresby');
