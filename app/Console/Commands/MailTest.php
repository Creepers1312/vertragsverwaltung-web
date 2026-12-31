<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

class MailTest extends Command
{
    protected $signature = 'app:mail-test {email : Empfänger}';

    protected $description = 'Testmail direkt über den eingestellten Mailserver senden';

    public function handle(): int
    {
        if (config('mail.default') === 'log') {
            $this->error('Es ist kein Mailserver eingestellt (MAIL_HOST in der .env).');

            return self::FAILURE;
        }
        try {
            Mail::raw('Der Mailversand der Vertragsverwaltung funktioniert.', fn ($m) => $m->to($this->argument('email'))->subject('Testmail'));
        } catch (Throwable $e) {
            $this->error('Senden fehlgeschlagen: '.$e->getMessage());

            return self::FAILURE;
        }
        $this->info('Testmail an den Mailserver übergeben.');

        return self::SUCCESS;
    }
}
