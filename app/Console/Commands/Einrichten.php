<?php

namespace App\Console\Commands;

use App\Enums\Rolle;
use App\Models\Einladung;
use App\Models\Mandant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class Einrichten extends Command
{
    protected $signature = 'app:einrichten {haushalt : Name des Haushalts} {email : E-Mail des ersten Verwalters}';

    protected $description = 'Haushalt anlegen und den Einladungslink für den ersten Verwalter ausgeben';

    public function handle(): int
    {
        if (! filter_var($this->argument('email'), FILTER_VALIDATE_EMAIL)) {
            $this->error('Die E-Mail-Adresse ist ungültig.');

            return self::FAILURE;
        }
        if (Mandant::exists()) {
            $this->error('Es ist schon ein Haushalt eingerichtet.');

            return self::FAILURE;
        }

        $link = DB::transaction(function () {
            $mandant = Mandant::create(['name' => $this->argument('haushalt')]);

            return Einladung::ausstellen($mandant, $this->argument('email'), Rolle::Verwalter)[1];
        });
        $this->line($link);

        return self::SUCCESS;
    }
}
