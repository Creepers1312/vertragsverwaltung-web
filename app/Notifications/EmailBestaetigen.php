<?php

namespace App\Notifications;

use App\Support\Mailtext;
use App\Support\Mailversand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Geht an die neue Adresse. Verschlüsselt in der Warteschlange, weil der Link die Anmeldeadresse ändert. */
class EmailBestaetigen extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public const STUNDEN = 24;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public function __construct(private string $name, #[\SensitiveParameter] private string $link) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return Mailversand::nachricht()
            ->subject('Neue E-Mail-Adresse bestätigen')
            ->greeting('Hallo '.Mailtext::sicher($this->name).'!')
            ->line('Mit dieser Adresse möchtest du dich künftig anmelden. Bitte bestätige, dass sie dir gehört.')
            ->action('Adresse bestätigen', $this->link)
            ->line('Der Link gilt '.self::STUNDEN.' Stunden. Bis dahin gilt deine bisherige Adresse. Wenn du das nicht angefordert hast, musst du nichts tun.')
            ->salutation(config('app.name'));
    }
}
