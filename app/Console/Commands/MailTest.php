<?php

namespace App\Console\Commands;

use App\Support\Mailversand;
use Illuminate\Console\Command;

class MailTest extends Command
{
    protected $signature = 'app:mail-test {email : Empfänger}';

    protected $description = 'Testmail direkt über den eingestellten Mailserver senden';

    public function handle(): int
    {
        if (! Mailversand::aktiv()) {
            $this->error('Es ist kein Mailserver eingestellt (in der Anwendung unter Einstellungen → Benachrichtigungen).');

            return self::FAILURE;
        }
        if ($fehler = Mailversand::testen($this->argument('email'))) {
            $this->error($fehler['ursache']);
            $this->line($fehler['meldung']);

            return self::FAILURE;
        }
        $this->info('Testmail an den Mailserver übergeben.');

        return self::SUCCESS;
    }
}
