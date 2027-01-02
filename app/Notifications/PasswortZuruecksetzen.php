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
            ->subject(__('Neues Passwort festlegen'))
            ->greeting(__('Hallo :name!', ['name' => Mailtext::sicher($notifiable->name)]))
            ->line(__('Über diesen Link legst du ein neues Passwort fest.'))
            ->action(__('Neues Passwort festlegen'), route('password.reset', ['token' => $this->token, 'email' => $notifiable->email]))
            ->line(__('Der Link gilt :minuten Minuten. Wenn du das nicht angefordert hast, musst du nichts tun.', ['minuten' => config('auth.passwords.users.expire')]))
            ->salutation(config('app.name'));
    }
}
