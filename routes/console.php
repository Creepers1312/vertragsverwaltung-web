<?php

use App\Models\Einladung;
use Illuminate\Support\Facades\Schedule;

Schedule::command('auth:clear-resets')->daily();
Schedule::call(fn () => Einladung::where('gueltig_bis', '<', now()->subDays(30))->delete())->name('alte-einladungen')->daily();
