<?php

namespace App\Console\Commands;

use App\Models\Einladung;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class ZugangLink extends Command
{
    protected $signature = 'app:zugang {email : E-Mail der Person}';

    protected $description = 'Link für ein neues Passwort oder eine offene Einladung ausgeben, wenn keine E-Mail ankommt';

    public function handle(): int
    {
        $email = Str::lower(trim($this->argument('email')));

        if ($user = User::where('email', $email)->first()) {
            $this->line(route('password.reset', ['token' => Password::createToken($user), 'email' => $email]));

            return self::SUCCESS;
        }
        if ($einladung = Einladung::where('email', $email)->first()) {
            $this->line(Einladung::ausstellen($einladung->mandant, $email, $einladung->rolle)[1]);

            return self::SUCCESS;
        }

        $this->error('Zu dieser Adresse gibt es weder ein Konto noch eine Einladung.');

        return self::FAILURE;
    }
}
