<?php

namespace App\Notifications;

use App\Models\Einladung;
use App\Support\Mailtext;
use App\Support\Mailversand;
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
        [$haushalt, $von] = [Mailtext::sicher($this->haushalt), Mailtext::sicher($this->von)];

        return Mailversand::nachricht()
            ->subject(__('Einladung: :haushalt', ['haushalt' => $haushalt]))
            ->greeting(__('Hallo!'))
            ->line(__(':von lädt dich ein, die Verträge von „:haushalt“ gemeinsam im Blick zu behalten.', ['von' => $von, 'haushalt' => $haushalt]))
            ->action(__('Einladung annehmen'), $this->link)
            ->line(__('Der Link gilt :tage Tage. Wenn du damit nichts anfangen kannst, ignoriere diese E-Mail einfach.', ['tage' => Einladung::GUELTIG_TAGE]))
            ->salutation(config('app.name'));
    }
}
