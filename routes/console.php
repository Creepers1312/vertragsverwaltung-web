<?php

use App\Models\Einladung;
use Illuminate\Support\Facades\Schedule;

Schedule::command('app:erinnern')->hourly()->between('7:00', '21:00')->timezone(config('app.anzeige_zeitzone'))->withoutOverlapping(30);
Schedule::command('auth:clear-resets')->daily();
Schedule::call(fn () => Einladung::where('gueltig_bis', '<', now()->subDays(30))->delete())->name('alte-einladungen')->daily();
