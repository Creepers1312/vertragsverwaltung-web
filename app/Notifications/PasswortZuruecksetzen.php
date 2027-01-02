<?php

namespace App\Notifications;

use App\Support\Mailtext;
use App\Support\Mailversand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Verschlüsselt in der Warteschlange, weil der Link den Zugang gewährt */
class PasswortZuruecksetzen extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public function __construct(#[\SensitiveParameter] private string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return Mailversand::nachricht()
            ->subject('Neues Passwort festlegen')
            ->greeting('Hallo '.Mailtext::sicher($notifiable->name).'!')
            ->line('Über diesen Link legst du ein neues Passwort fest.')
            ->action('Neues Passwort festlegen', route('password.reset', ['token' => $this->token, 'email' => $notifiable->email]))
            ->line('Der Link gilt '.config('auth.passwords.users.expire').' Minuten. Wenn du das nicht angefordert hast, musst du nichts tun.')
            ->salutation(config('app.name'));
    }
}
