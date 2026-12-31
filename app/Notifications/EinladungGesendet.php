<?php

namespace App\Notifications;

use App\Models\Einladung;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Verschlüsselt in der Warteschlange, weil der Link den Zugang gewährt */
class EinladungGesendet extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [60, 300, 900, 3600];

    public function __construct(private string $haushalt, private string $von, private string $link) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Einladung: {$this->haushalt}")
            ->greeting('Hallo!')
            ->line("{$this->von} lädt dich ein, die Verträge von „{$this->haushalt}“ gemeinsam im Blick zu behalten.")
            ->action('Einladung annehmen', $this->link)
            ->line('Der Link gilt '.Einladung::GUELTIG_TAGE.' Tage. Wenn du damit nichts anfangen kannst, ignoriere diese E-Mail einfach.')
            ->salutation(config('app.name'));
    }
}
