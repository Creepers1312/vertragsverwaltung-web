<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\ZweiterFaktor;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class FaktorAus extends Command
{
    protected $signature = 'app:faktor-aus {email : E-Mail der Person}';

    protected $description = 'Zweiten Faktor einer Person ausschalten, wenn Gerät und Ersatzcodes verloren sind';

    public function handle(): int
    {
        $user = User::where('email', Str::lower(trim($this->argument('email'))))->first();
        if (! $user?->faktorAktiv()) {
            $this->error($user ? 'Bei diesem Konto ist kein zweiter Faktor eingeschaltet.' : 'Zu dieser Adresse gibt es kein Konto.');

            return self::FAILURE;
        }
        ZweiterFaktor::ausschalten($user);
        $this->info('Der zweite Faktor ist ausgeschaltet. Die Anmeldung geht wieder allein mit dem Passwort.');

        return self::SUCCESS;
    }
}
