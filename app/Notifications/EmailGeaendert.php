<?php

namespace App\Notifications;

use App\Support\Mailtext;
use App\Support\Mailversand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Geht an die bisherige Adresse, damit eine fremde Änderung auffällt */
class EmailGeaendert extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public function __construct(private string $name) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return Mailversand::nachricht()
            ->subject(__('Deine E-Mail-Adresse wurde geändert'))
            ->greeting(__('Hallo :name!', ['name' => Mailtext::sicher($this->name)]))
            ->line(__('Für dein Konto gilt ab jetzt eine andere E-Mail-Adresse. An diese hier schreiben wir nicht mehr.'))
            ->line(__('Warst du das nicht? Dann wende dich bitte gleich an die Person, die eure Vertragsverwaltung betreibt.'))
            ->salutation(config('app.name'));
    }
}
